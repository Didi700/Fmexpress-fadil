<?php

namespace Tests\Feature\Admin;

use App\Models\Envoi;
use App\Models\EnvoiLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class SuppressionLogiqueTest extends TestCase
{
    use RefreshDatabase;

    public function test_un_utilisateur_supprime_ne_peut_plus_se_connecter(): void
    {
        $admin = User::factory()->admin()->create(['email' => 'a@b.fr', 'password' => 'password123']);
        $admin->delete();

        $this->assertSoftDeleted($admin);
        $this->postJson('/api/v1/auth/login', ['email' => 'a@b.fr', 'password' => 'password123'])->assertStatus(401);
    }

    public function test_le_token_d_un_utilisateur_supprime_est_refuse(): void
    {
        $admin = User::factory()->admin()->create();
        $token = $admin->createToken('mobile')->plainTextToken;
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertOk();

        $admin->delete();

        $this->app['auth']->forgetGuards();
        $this->withToken($token)->getJson('/api/v1/auth/me')->assertStatus(401);
    }

    public function test_l_email_d_un_compte_supprime_reste_reserve_avec_message_clair(): void
    {
        User::factory()->admin()->create(['email' => 'ancien@fmexpress.test'])->delete();

        $this->postJson('/api/v1/auth/register', [
            'prenom' => 'Nou', 'nom' => 'Veau', 'email' => 'Ancien@fmexpress.test',
            'password' => 'motdepasse', 'password_confirmation' => 'motdepasse',
        ])->assertStatus(422)
            ->assertJsonPath('errors.email.0', 'Cette adresse e-mail appartient à un compte supprimé et ne peut pas être réutilisée. Contactez le support.');

        $this->assertSame(1, User::withTrashed()->where('email', 'ancien@fmexpress.test')->count());
    }

    public function test_changer_son_email_vers_celui_d_un_compte_supprime_est_refuse(): void
    {
        User::factory()->admin()->create(['email' => 'ancien@fmexpress.test'])->delete();
        $client = User::factory()->create();

        \Laravel\Sanctum\Sanctum::actingAs($client);

        $this->putJson('/api/v1/profil', ['prenom' => 'A', 'nom' => 'B', 'email' => 'ancien@fmexpress.test'])
            ->assertStatus(422)->assertJsonValidationErrors('email');
    }

    public function test_l_historique_garde_le_nom_de_l_admin_supprime(): void
    {
        $admin = User::factory()->admin()->create(['prenom' => 'Jean', 'nom' => 'Admin']);
        $envoi = Envoi::factory()->create();
        EnvoiLog::create(['envoi_id' => $envoi->id, 'admin_id' => $admin->id, 'action' => 'Changement de statut', 'ancienne_valeur' => 'A', 'nouvelle_valeur' => 'B']);

        $admin->delete();

        $log = EnvoiLog::with('admin')->first();
        $this->assertNotNull($log);
        $this->assertSame('Jean', $log->admin->prenom);
    }
}
