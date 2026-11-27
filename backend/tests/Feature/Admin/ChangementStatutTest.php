<?php

namespace Tests\Feature\Admin;

use App\Models\Envoi;
use App\Models\EnvoiLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use RuntimeException;
use Tests\TestCase;

class ChangementStatutTest extends TestCase
{
    use RefreshDatabase;

    public function test_acces(): void
    {
        $envoi = Envoi::factory()->create();

        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => 'CONFIRMEE'])->assertStatus(401);

        Sanctum::actingAs(User::factory()->create());
        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => 'CONFIRMEE'])->assertStatus(403);
        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/paiement", ['statut_paiement' => 'PAYE'])->assertStatus(403);

        $this->assertSame('EN_ATTENTE_CONFIRMATION', $envoi->fresh()->statut);
        $this->assertSame(0, EnvoiLog::count());
    }

    public function test_changement_de_statut_journalise_avec_admin_id(): void
    {
        $admin = User::factory()->admin()->create();
        $envoi = Envoi::factory()->create();
        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => 'CONFIRMEE'])
            ->assertOk()
            ->assertJsonPath('data.statut', 'CONFIRMEE')
            ->assertJsonPath('data.logs.0.action', 'Changement de statut')
            ->assertJsonPath('data.logs.0.admin.id', $admin->id);

        $this->assertDatabaseHas('envoi_logs', [
            'envoi_id' => $envoi->id, 'admin_id' => $admin->id, 'action' => 'Changement de statut',
            'ancienne_valeur' => 'EN_ATTENTE_CONFIRMATION', 'nouvelle_valeur' => 'CONFIRMEE',
        ]);
        $this->assertSame('CONFIRMEE', $envoi->fresh()->statut);
    }

    public function test_les_transitions_sont_libres(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $envoi = Envoi::factory()->create(['statut' => 'EN_TRANSIT']);

        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => 'CONFIRMEE'])->assertOk(); // retour en arrière
        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => 'ARRIVE_BENIN'])->assertOk(); // saut

        $this->assertSame(2, EnvoiLog::count());
    }

    public function test_aucun_log_si_la_valeur_est_inchangee(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $envoi = Envoi::factory()->create(['statut' => 'EN_TRANSIT']);

        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => 'EN_TRANSIT'])
            ->assertOk()->assertJsonPath('message', 'Aucun changement : la valeur est déjà celle demandée.');

        $this->assertSame(0, EnvoiLog::count());
    }

    public function test_statut_invalide_ou_manquant(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $envoi = Envoi::factory()->create();

        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => 'NIMPORTE'])->assertStatus(422)->assertJsonValidationErrors('statut');
        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", [])->assertStatus(422);
        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => ['EN_TRANSIT']])->assertStatus(422);
        $this->assertSame(0, EnvoiLog::count());
    }

    public function test_envoi_introuvable(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->patchJson('/api/v1/admin/envois/99999/statut', ['statut' => 'CONFIRMEE'])->assertStatus(404);
    }

    public function test_un_envoi_livre_ou_annule_n_est_modifiable_que_par_un_super_admin(): void
    {
        foreach (['LIVRE', 'ANNULEE'] as $final) {
            $envoi = Envoi::factory()->create(['statut' => $final]);
            $logsAvant = EnvoiLog::count();

            Sanctum::actingAs(User::factory()->admin()->create());
            $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => 'EN_TRANSIT'])
                ->assertStatus(403)->assertJsonPath('success', false);
            // même une « non-modification » est refusée : pas d'information sur l'état par ce biais
            $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => $final])->assertStatus(403);
            $this->assertSame($final, $envoi->fresh()->statut);
            $this->assertSame($logsAvant, EnvoiLog::count());

            $this->app['auth']->forgetGuards();
            $super = User::factory()->superAdmin()->create();
            Sanctum::actingAs($super);
            $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => 'EN_TRANSIT'])->assertOk();

            $this->assertSame('EN_TRANSIT', $envoi->fresh()->statut);
            $this->assertDatabaseHas('envoi_logs', ['envoi_id' => $envoi->id, 'admin_id' => $super->id, 'ancienne_valeur' => $final]);
            $this->app['auth']->forgetGuards();
        }
    }

    public function test_un_admin_peut_passer_un_envoi_en_livre(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $envoi = Envoi::factory()->create(['statut' => 'EN_LIVRAISON']);

        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => 'LIVRE'])->assertOk();
    }

    public function test_changement_de_paiement_journalise(): void
    {
        $admin = User::factory()->admin()->create();
        $envoi = Envoi::factory()->create();
        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/paiement", ['statut_paiement' => 'PAYE'])
            ->assertOk()->assertJsonPath('data.statut_paiement', 'PAYE');

        $this->assertDatabaseHas('envoi_logs', [
            'envoi_id' => $envoi->id, 'admin_id' => $admin->id, 'action' => 'Changement statut paiement',
            'ancienne_valeur' => 'EN_ATTENTE', 'nouvelle_valeur' => 'PAYE',
        ]);
    }

    public function test_paiement_non_verrouille_apres_annulation_et_validation(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $envoi = Envoi::factory()->create(['statut' => 'ANNULEE', 'statut_paiement' => 'PAYE']);

        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/paiement", ['statut_paiement' => 'REMBOURSE'])->assertOk();
        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/paiement", ['statut_paiement' => 'PAYE'])->assertOk();
        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/paiement", ['statut_paiement' => 'INCONNU'])->assertStatus(422);
        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/paiement", ['statut_paiement' => 'PAYE'])
            ->assertOk()->assertJsonPath('message', 'Aucun changement : la valeur est déjà celle demandée.');
        $this->assertSame(2, EnvoiLog::count());
    }

    public function test_le_client_ne_peut_pas_modifier_son_propre_paiement(): void
    {
        $client = User::factory()->create();
        $envoi = Envoi::factory()->for($client)->create();
        Sanctum::actingAs($client);

        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/paiement", ['statut_paiement' => 'PAYE'])->assertStatus(403);
        $this->assertSame('EN_ATTENTE', $envoi->fresh()->statut_paiement);
    }

    public function test_atomicite_le_statut_n_est_pas_modifie_si_le_log_echoue(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());
        $envoi = Envoi::factory()->create();

        EnvoiLog::creating(fn () => throw new RuntimeException('échec du log'));

        $this->withoutExceptionHandling();
        try {
            $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => 'CONFIRMEE']);
            $this->fail('Une exception était attendue.');
        } catch (RuntimeException) {
            $this->assertSame('EN_ATTENTE_CONFIRMATION', $envoi->fresh()->statut);
            $this->assertSame(0, EnvoiLog::count());
        }
    }
}
