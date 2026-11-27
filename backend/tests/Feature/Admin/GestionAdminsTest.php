<?php

namespace Tests\Feature\Admin;

use App\Exceptions\OperationImpossibleException;
use App\Models\Envoi;
use App\Models\EnvoiLog;
use App\Models\User;
use App\Services\AdminUserService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Hash;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class GestionAdminsTest extends TestCase
{
    use RefreshDatabase;

    private function donnees(array $surcharge = []): array
    {
        return array_merge([
            'prenom' => 'Nou', 'nom' => 'Veau', 'email' => 'Nouveau@Fmexpress.test', 'telephone' => '0600000000',
            'password' => 'unmotdepasse1', 'password_confirmation' => 'unmotdepasse1', 'role' => 'ADMIN',
        ], $surcharge);
    }

    public function test_reserve_aux_super_admins(): void
    {
        $this->getJson('/api/v1/admin/admins')->assertStatus(401);

        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $user) {
            $this->app['auth']->forgetGuards();
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/admin/admins')->assertStatus(403);
            $this->postJson('/api/v1/admin/admins', $this->donnees())->assertStatus(403);
            $this->deleteJson('/api/v1/admin/admins/1')->assertStatus(403);
        }

        $this->assertSame(0, User::where('email', 'nouveau@fmexpress.test')->count());
    }

    public function test_liste_des_admins_sans_clients_ni_secrets(): void
    {
        $super = User::factory()->superAdmin()->create();
        User::factory()->admin()->create(['prenom' => 'Jean']);
        User::factory()->admin()->create(['prenom' => 'Paul'])->delete();
        User::factory()->count(3)->create(); // clients
        Sanctum::actingAs($super);

        $r = $this->getJson('/api/v1/admin/admins')->assertOk()->assertJsonPath('data.meta.total', 2);
        foreach (['password', 'remember_token'] as $interdit) {
            $this->assertStringNotContainsString($interdit, $r->getContent());
        }

        $this->getJson('/api/v1/admin/admins?etat=supprimes')->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.supprime', true);
        $this->getJson('/api/v1/admin/admins?etat=tous')->assertJsonPath('data.meta.total', 3);
        $this->getJson('/api/v1/admin/admins?role=SUPER_ADMIN')->assertJsonPath('data.meta.total', 1);
        $this->getJson('/api/v1/admin/admins?search=jean')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/admin/admins?etat=nimporte')->assertStatus(422);
    }

    public function test_creation_d_un_admin(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());

        $this->postJson('/api/v1/admin/admins', $this->donnees())
            ->assertCreated()
            ->assertJsonPath('data.email', 'nouveau@fmexpress.test')
            ->assertJsonPath('data.role', 'ADMIN')
            ->assertJsonMissingPath('data.password');

        $user = User::firstWhere('email', 'nouveau@fmexpress.test');
        $this->assertTrue(Hash::check('unmotdepasse1', $user->password));
        $this->assertNotSame('unmotdepasse1', $user->password);

        // le nouvel admin peut se connecter
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => 'nouveau@fmexpress.test', 'password' => 'unmotdepasse1'])->assertOk();
    }

    public function test_creation_d_un_super_admin(): void
    {
        Sanctum::actingAs(User::factory()->superAdmin()->create());

        $this->postJson('/api/v1/admin/admins', $this->donnees(['role' => 'SUPER_ADMIN']))->assertCreated()->assertJsonPath('data.role', 'SUPER_ADMIN');
    }

    public function test_validation_de_la_creation(): void
    {
        User::factory()->create(['email' => 'pris@fmexpress.test']);
        Sanctum::actingAs(User::factory()->superAdmin()->create());

        $this->postJson('/api/v1/admin/admins', $this->donnees(['password' => 'court', 'password_confirmation' => 'court']))->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/admin/admins', $this->donnees(['password_confirmation' => 'autre']))->assertStatus(422)->assertJsonValidationErrors('password');
        $this->postJson('/api/v1/admin/admins', $this->donnees(['role' => 'CLIENT']))->assertStatus(422)->assertJsonValidationErrors('role');
        $this->postJson('/api/v1/admin/admins', $this->donnees(['role' => 'SUPERADMIN']))->assertStatus(422);
        $this->postJson('/api/v1/admin/admins', $this->donnees(['email' => 'pas-un-email']))->assertStatus(422)->assertJsonValidationErrors('email');
        $this->postJson('/api/v1/admin/admins', $this->donnees(['email' => 'PRIS@fmexpress.test']))->assertStatus(422)->assertJsonValidationErrors('email');
        $this->postJson('/api/v1/admin/admins', [])->assertStatus(422);
    }

    public function test_email_d_un_admin_supprime_reste_reserve_avec_message_clair(): void
    {
        User::factory()->admin()->create(['email' => 'ancien@fmexpress.test'])->delete();
        Sanctum::actingAs(User::factory()->superAdmin()->create());

        $this->postJson('/api/v1/admin/admins', $this->donnees(['email' => 'ancien@fmexpress.test']))
            ->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Cette adresse e-mail appartient à un compte supprimé : elle reste réservée.');
    }

    public function test_suppression_logique_revoque_les_tokens_et_garde_les_logs(): void
    {
        $super = User::factory()->superAdmin()->create();
        $cible = User::factory()->admin()->create(['email' => 'cible@fmexpress.test']);
        $token = $cible->createToken('mobile')->plainTextToken;
        $cible->createToken('web');
        $envoi = Envoi::factory()->create();
        EnvoiLog::create(['envoi_id' => $envoi->id, 'admin_id' => $cible->id, 'action' => 'Changement de statut', 'ancienne_valeur' => 'A', 'nouvelle_valeur' => 'B']);

        Sanctum::actingAs($super);
        $this->deleteJson("/api/v1/admin/admins/{$cible->id}")
            ->assertOk()->assertJsonPath('data.supprime', true)->assertJsonPath('success', true);

        $this->assertSoftDeleted('users', ['id' => $cible->id]);
        $this->assertSame(0, $cible->tokens()->count());
        $this->assertSame(1, EnvoiLog::where('admin_id', $cible->id)->count());   // historique préservé
        $this->assertSame('Changement de statut', EnvoiLog::with('admin')->first()->action);
        $this->assertSame($cible->id, EnvoiLog::with('admin')->first()->admin->id);

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->postJson('/api/v1/auth/login', ['email' => 'cible@fmexpress.test', 'password' => 'password123'])->assertStatus(401);
    }

    public function test_on_ne_peut_pas_se_supprimer_soi_meme(): void
    {
        $super = User::factory()->superAdmin()->create();
        User::factory()->superAdmin()->create();
        Sanctum::actingAs($super);

        $this->deleteJson("/api/v1/admin/admins/{$super->id}")
            ->assertStatus(422)->assertJsonPath('message', 'Vous ne pouvez pas supprimer votre propre compte.');

        $this->assertNotSoftDeleted('users', ['id' => $super->id]);
    }

    public function test_le_dernier_super_admin_ne_peut_pas_etre_supprime(): void
    {
        $a = User::factory()->superAdmin()->create();
        $b = User::factory()->superAdmin()->create();
        $service = app(AdminUserService::class);

        $service->supprimer($a, $b->id);   // A supprime B : il reste A seul

        // Course : B (acteur dont la requête était déjà en cours) tente de supprimer A.
        try {
            $service->supprimer($b, $a->id);
            $this->fail('Une exception était attendue.');
        } catch (OperationImpossibleException $e) {
            $this->assertSame('Impossible de supprimer le dernier super admin.', $e->getMessage());
        }

        $this->assertNotSoftDeleted('users', ['id' => $a->id]);
        $this->assertSame(1, User::where('role', 'SUPER_ADMIN')->count());
    }

    public function test_un_super_admin_peut_en_supprimer_un_autre_et_un_admin_simple(): void
    {
        $super = User::factory()->superAdmin()->create();
        $autre = User::factory()->superAdmin()->create();
        $admin = User::factory()->admin()->create();
        Sanctum::actingAs($super);

        $this->deleteJson("/api/v1/admin/admins/{$admin->id}")->assertOk();
        $this->deleteJson("/api/v1/admin/admins/{$autre->id}")->assertOk();

        $this->assertSame(1, User::where('role', 'SUPER_ADMIN')->count());
        $this->deleteJson("/api/v1/admin/admins/{$super->id}")->assertStatus(422);
    }

    public function test_suppression_d_un_client_d_un_inconnu_ou_d_un_deja_supprime_donne_404(): void
    {
        $client = User::factory()->create();
        $deja = User::factory()->admin()->create();
        $deja->delete();
        Sanctum::actingAs(User::factory()->superAdmin()->create());

        $this->deleteJson("/api/v1/admin/admins/{$client->id}")->assertStatus(404);   // un client n'est pas un admin
        $this->deleteJson("/api/v1/admin/admins/{$deja->id}")->assertStatus(404);
        $this->deleteJson('/api/v1/admin/admins/99999')->assertStatus(404);
        $this->assertNotSoftDeleted('users', ['id' => $client->id]);
    }
}
