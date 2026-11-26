<?php

namespace Tests\Feature\Api;

use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class AuthTest extends TestCase
{
    use RefreshDatabase;

    private function donneesInscription(array $surcharge = []): array
    {
        return array_merge([
            'prenom' => 'Awa', 'nom' => 'Dossou', 'email' => 'Awa@Example.com',
            'password' => 'motdepasse', 'password_confirmation' => 'motdepasse',
            'telephone' => '0601020304', 'device_name' => 'iphone',
        ], $surcharge);
    }

    public function test_inscription_cree_un_client_avec_token(): void
    {
        $r = $this->postJson('/api/v1/auth/register', $this->donneesInscription());

        $r->assertCreated()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.user.role', 'CLIENT')
            ->assertJsonPath('data.user.email', 'awa@example.com')
            ->assertJsonStructure(['data' => ['token', 'token_type', 'expires_at', 'user'], 'message', 'errors']);
        $r->assertJsonMissingPath('data.user.password');
        $this->assertNotNull($r->json('data.expires_at'));
    }

    public function test_inscription_ignore_un_role_envoye(): void
    {
        $this->postJson('/api/v1/auth/register', $this->donneesInscription(['role' => 'SUPER_ADMIN']))
            ->assertCreated()->assertJsonPath('data.user.role', 'CLIENT');

        $this->assertSame('CLIENT', User::first()->role);
    }

    public function test_mot_de_passe_de_moins_de_8_caracteres_refuse(): void
    {
        $this->postJson('/api/v1/auth/register', $this->donneesInscription(['password' => 'court', 'password_confirmation' => 'court']))
            ->assertStatus(422)->assertJsonPath('success', false)->assertJsonValidationErrors('password');
    }

    public function test_email_deja_utilise_refuse(): void
    {
        User::factory()->create(['email' => 'awa@example.com']);

        $this->postJson('/api/v1/auth/register', $this->donneesInscription())->assertStatus(422);
    }

    public function test_connexion_ok_et_mauvais_mot_de_passe(): void
    {
        User::factory()->create(['email' => 'a@b.fr', 'password' => 'password123']);

        $this->postJson('/api/v1/auth/login', ['email' => 'a@b.fr', 'password' => 'password123'])
            ->assertOk()->assertJsonStructure(['data' => ['token']]);

        $this->postJson('/api/v1/auth/login', ['email' => 'a@b.fr', 'password' => 'faux'])
            ->assertStatus(401)->assertJsonPath('success', false);

        $this->postJson('/api/v1/auth/login', ['email' => 'inconnu@b.fr', 'password' => 'password123'])
            ->assertStatus(401);
    }

    public function test_un_seul_token_par_appareil(): void
    {
        $user = User::factory()->create(['email' => 'a@b.fr', 'password' => 'password123']);
        $d = ['email' => 'a@b.fr', 'password' => 'password123'];

        $this->postJson('/api/v1/auth/login', $d + ['device_name' => 'iphone']);
        $this->postJson('/api/v1/auth/login', $d + ['device_name' => 'iphone']);
        $this->assertSame(1, $user->tokens()->count());

        $this->postJson('/api/v1/auth/login', $d + ['device_name' => 'android']);
        $this->assertSame(2, $user->tokens()->count());
    }

    public function test_me_exige_un_token_et_logout_le_revoque(): void
    {
        $this->getJson('/api/v1/auth/me')->assertStatus(401)->assertJsonPath('success', false);

        $user = User::factory()->create(['email' => 'a@b.fr', 'password' => 'password123']);
        $token = $this->postJson('/api/v1/auth/login', ['email' => 'a@b.fr', 'password' => 'password123'])->json('data.token');

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk()->assertJsonPath('data.id', $user->id);
        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $this->assertSame(0, $user->tokens()->count());
    }

    public function test_token_expire_refuse(): void
    {
        $user = User::factory()->create();
        $token = $user->createToken('mobile')->plainTextToken;

        $this->travel(31)->days();

        $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_throttle_sur_login(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'x@y.fr', 'password' => 'faux'])->assertStatus(401);
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'x@y.fr', 'password' => 'faux'])
            ->assertStatus(429)->assertJsonPath('success', false);
    }

    public function test_changement_de_mot_de_passe_revoque_les_autres_appareils(): void
    {
        $user = User::factory()->create(['email' => 'a@b.fr', 'password' => 'password123']);
        $d = ['email' => 'a@b.fr', 'password' => 'password123'];
        $t1 = $this->postJson('/api/v1/auth/login', $d + ['device_name' => 'iphone'])->json('data.token');
        $this->postJson('/api/v1/auth/login', $d + ['device_name' => 'android']);

        $this->withToken($t1)->putJson('/api/v1/profil/password', [
            'current_password' => 'password123', 'password' => 'nouveaumdp1', 'password_confirmation' => 'nouveaumdp1',
        ])->assertOk();

        $this->assertSame(1, $user->tokens()->count());
    }
}
