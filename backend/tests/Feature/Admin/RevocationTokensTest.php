<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\PersonalAccessToken;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class RevocationTokensTest extends TestCase
{
    use RefreshDatabase;

    private function agirEn(User $user): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($user);
    }

    /** Appel authentifié avec un VRAI token Bearer (et non actingAs). */
    private function avecToken(string $plain): \Illuminate\Testing\TestResponse
    {
        $this->app['auth']->forgetGuards();

        return $this->withHeader('Authorization', 'Bearer '.$plain)->getJson('/api/v1/auth/me');
    }

    public function test_acces_reserve_aux_admins(): void
    {
        $cible = User::factory()->create();

        $this->getJson("/api/v1/admin/security/users/{$cible->id}/tokens")->assertStatus(401);
        $this->deleteJson('/api/v1/admin/security/tokens/1')->assertStatus(401);

        $this->agirEn(User::factory()->create());
        $this->getJson("/api/v1/admin/security/users/{$cible->id}/tokens")->assertStatus(403);
        $this->deleteJson('/api/v1/admin/security/tokens/1')->assertStatus(403);
        $this->deleteJson("/api/v1/admin/security/users/{$cible->id}/tokens")->assertStatus(403);
    }

    public function test_liste_des_tokens_sans_jamais_la_valeur(): void
    {
        $cible = User::factory()->create();
        $plain = $cible->createToken('iphone', ['*'], now()->addDays(30))->plainTextToken;
        $cible->createToken('vieux', ['*'], now()->subDay());
        $this->agirEn(User::factory()->admin()->create());

        $r = $this->getJson("/api/v1/admin/security/users/{$cible->id}/tokens")->assertOk();

        $tokens = $r->json('data.tokens');
        $this->assertCount(2, $tokens);
        $this->assertEqualsCanonicalizing(['id', 'nom', 'derniere_utilisation', 'expire_le', 'expire', 'cree_le'], array_keys($tokens[0]));
        $this->assertEqualsCanonicalizing(['iphone', 'vieux'], array_column($tokens, 'nom'));
        $this->assertEqualsCanonicalizing([false, true], array_column($tokens, 'expire'));

        $brut = $r->getContent();
        $this->assertStringNotContainsString($plain, $brut);
        $this->assertStringNotContainsString(explode('|', $plain)[1], $brut);                       // partie secrète
        $this->assertStringNotContainsString(PersonalAccessToken::first()->token, $brut);           // empreinte stockée
        $this->assertStringNotContainsString('"token"', $brut);
    }

    public function test_revocation_d_un_token_est_effective_et_journalisee(): void
    {
        $cible = User::factory()->create();
        $plain = $cible->createToken('iphone')->plainTextToken;
        $autre = $cible->createToken('android')->plainTextToken;
        $tokenId = $cible->tokens()->where('name', 'iphone')->value('id');
        $admin = User::factory()->admin()->create();

        $this->avecToken($plain)->assertOk();   // le token fonctionne avant

        $this->agirEn($admin);
        $this->deleteJson("/api/v1/admin/security/tokens/{$tokenId}")->assertOk()->assertJsonPath('data.token_id', $tokenId);

        $this->avecToken($plain)->assertStatus(401);   // révoqué : refusé
        $this->avecToken($autre)->assertOk();          // les autres tokens ne sont pas touchés

        $log = ActivityLog::where('evenement', ActivityLog::TOKEN_REVOKED)->sole();
        $this->assertSame($admin->id, $log->user_id);   // acteur
        $this->assertSame($cible->id, $log->meta['cible_id']);   // cible
        $this->assertSame("token #{$tokenId}", $log->meta['ancienne_valeur']);
        $this->assertStringNotContainsString(explode('|', $plain)[1], json_encode($log->toArray()));
    }

    public function test_revocation_de_tous_les_tokens_d_un_utilisateur(): void
    {
        $cible = User::factory()->create();
        $a = $cible->createToken('iphone')->plainTextToken;
        $b = $cible->createToken('android')->plainTextToken;
        $intact = User::factory()->create()->createToken('autre')->plainTextToken;

        $this->agirEn(User::factory()->admin()->create());
        $this->deleteJson("/api/v1/admin/security/users/{$cible->id}/tokens")->assertOk()->assertJsonPath('data.tokens_revoques', 2);

        $this->avecToken($a)->assertStatus(401);
        $this->avecToken($b)->assertStatus(401);
        $this->avecToken($intact)->assertOk();
        $this->assertSame('2 token(s)', ActivityLog::where('evenement', ActivityLog::TOKEN_REVOKED)->sole()->meta['ancienne_valeur']);
    }

    public function test_un_admin_n_agit_que_sur_des_clients(): void
    {
        $admin = User::factory()->admin()->create();
        $client = User::factory()->create();
        $client->createToken('y');

        foreach ([User::factory()->superAdmin()->create(), User::factory()->admin()->create(), $admin] as $interdit) {
            $plain = $interdit->createToken('mac')->plainTextToken;
            $tokenId = $interdit->tokens()->value('id');

            $this->agirEn($admin);
            $this->deleteJson("/api/v1/admin/security/tokens/{$tokenId}")->assertStatus(403);
            $this->deleteJson("/api/v1/admin/security/users/{$interdit->id}/tokens")->assertStatus(403);
            $this->getJson("/api/v1/admin/security/users/{$interdit->id}/tokens")->assertStatus(403);

            $this->avecToken($plain)->assertOk();   // toujours valide
        }

        $this->assertSame(0, ActivityLog::where('evenement', ActivityLog::TOKEN_REVOKED)->count());
        $this->assertSame(9, ActivityLog::where('evenement', ActivityLog::ACCESS_DENIED)->where('user_id', $admin->id)->count());   // tentatives tracées

        // Sur un client : autorisé.
        $this->agirEn($admin);
        $this->deleteJson("/api/v1/admin/security/users/{$client->id}/tokens")->assertOk();
    }

    public function test_seul_un_super_admin_touche_aux_tokens_des_admins(): void
    {
        $super = User::factory()->superAdmin()->create();
        $cibles = [User::factory()->admin()->create(), User::factory()->superAdmin()->create()];
        $plains = array_map(fn (User $u) => $u->createToken('x')->plainTextToken, $cibles);

        $this->agirEn($super);
        $this->getJson("/api/v1/admin/security/users/{$cibles[0]->id}/tokens")->assertOk();
        $tokenId = $cibles[0]->tokens()->value('id');
        $this->deleteJson("/api/v1/admin/security/tokens/{$tokenId}")->assertOk();
        $this->deleteJson("/api/v1/admin/security/users/{$cibles[1]->id}/tokens")->assertOk();

        $this->avecToken($plains[0])->assertStatus(401);
        $this->avecToken($plains[1])->assertStatus(401);
        $this->assertSame(['WARNING', 'WARNING'], ActivityLog::where('evenement', ActivityLog::TOKEN_REVOKED)->orderBy('id')->pluck('gravite')->all());
    }

    public function test_cibles_inexistantes(): void
    {
        $this->agirEn(User::factory()->admin()->create());

        $this->deleteJson('/api/v1/admin/security/tokens/99999')->assertStatus(404);
        $this->deleteJson('/api/v1/admin/security/users/99999/tokens')->assertStatus(404);
        $this->getJson('/api/v1/admin/security/users/99999/tokens')->assertStatus(404);
        $this->assertSame(0, ActivityLog::where('evenement', ActivityLog::TOKEN_REVOKED)->count());
    }

    public function test_la_consultation_des_tokens_est_une_lecture_sensible(): void
    {
        $admin = User::factory()->admin()->create();
        $cible = User::factory()->create();
        $this->agirEn($admin);
        $this->getJson("/api/v1/admin/security/users/{$cible->id}/tokens")->assertOk();

        $this->assertSame(1, ActivityLog::where('evenement', ActivityLog::SENSITIVE_READ)->where('user_id', $admin->id)->count());
    }
}
