<?php

namespace Tests\Feature\Admin;

use App\Models\Envoi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class DashboardAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_acces_reserve_aux_admins(): void
    {
        $this->getJson('/api/v1/admin/dashboard')->assertStatus(401);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/admin/dashboard')->assertStatus(403);
    }

    public function test_compteurs_et_deux_chiffres_d_affaires(): void
    {
        $client = User::factory()->create();
        User::factory()->create(); // 2e client
        User::factory()->admin()->create(); // ne compte pas comme client

        // Ce mois-ci
        Envoi::factory()->for($client)->create(['statut' => 'LIVRE', 'statut_paiement' => 'PAYE', 'prix_total' => 100]);
        Envoi::factory()->for($client)->create(['statut' => 'EN_TRANSIT', 'statut_paiement' => 'EN_ATTENTE', 'prix_total' => 50]);
        Envoi::factory()->for($client)->create(['statut' => 'ANNULEE', 'statut_paiement' => 'REMBOURSE', 'prix_total' => 70]);
        Envoi::factory()->for($client)->create(['statut' => 'EN_ATTENTE_CONFIRMATION', 'statut_paiement' => 'EN_ATTENTE', 'prix_total' => 10]);
        // Ancien mois
        Envoi::factory()->for($client)->create(['statut' => 'LIVRE', 'statut_paiement' => 'PAYE', 'prix_total' => 1000, 'created_at' => now()->subMonths(2)]);

        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/v1/admin/dashboard')->assertOk()
            ->assertJsonPath('data.stats.total_envois', 5)
            ->assertJsonPath('data.stats.total_clients', 2)
            ->assertJsonPath('data.stats.en_attente', 1)
            ->assertJsonPath('data.stats.en_transit', 1)
            ->assertJsonPath('data.stats.livres', 2)
            ->assertJsonPath('data.stats.annules', 1)
            // encaissé = PAYE uniquement (REMBOURSE et EN_ATTENTE exclus)
            ->assertJsonPath('data.stats.ca_encaisse_total', 1100)
            ->assertJsonPath('data.stats.ca_encaisse_mois', 100)
            // potentiel = tout sauf ANNULEE
            ->assertJsonPath('data.stats.ca_potentiel_total', 1160)
            ->assertJsonPath('data.stats.ca_potentiel_mois', 160)
            ->assertJsonCount(5, 'data.derniers_envois');
    }

    public function test_derniers_envois_limites_a_10_sans_donnee_secrete(): void
    {
        Envoi::factory()->count(12)->create();
        Sanctum::actingAs(User::factory()->admin()->create());

        $r = $this->getJson('/api/v1/admin/dashboard')->assertOk()->assertJsonCount(10, 'data.derniers_envois');

        $this->assertStringNotContainsString('password', $r->getContent());
        $this->assertStringNotContainsString('remember_token', $r->getContent());
    }

    public function test_dashboard_vide(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/v1/admin/dashboard')->assertOk()
            ->assertJsonPath('data.stats.ca_encaisse_total', 0)
            ->assertJsonPath('data.stats.ca_potentiel_mois', 0)
            ->assertJsonCount(0, 'data.derniers_envois');
    }
}
