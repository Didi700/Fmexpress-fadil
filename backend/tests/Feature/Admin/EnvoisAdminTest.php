<?php

namespace Tests\Feature\Admin;

use App\Models\Envoi;
use App\Models\EnvoiLog;
use App\Models\LigneEnvoi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EnvoisAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Sanctum::actingAs(User::factory()->admin()->create());
    }

    public function test_acces_refuse_a_un_client_et_a_un_anonyme(): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/admin/envois')->assertStatus(403);
        $this->getJson('/api/v1/admin/envois/1')->assertStatus(403);
    }

    public function test_voit_les_envois_de_tous_les_clients_avec_pagination(): void
    {
        Envoi::factory()->count(15)->create();

        $this->getJson('/api/v1/admin/envois')->assertOk()
            ->assertJsonCount(10, 'data.items')
            ->assertJsonPath('data.meta.total', 15)
            ->assertJsonPath('data.meta.last_page', 2)
            ->assertJsonStructure(['data' => ['items' => [['id', 'numero_suivi', 'client' => ['id', 'email'], 'lignes_count']]]]);

        $this->getJson('/api/v1/admin/envois?per_page=5&page=3')->assertJsonCount(5, 'data.items');
    }

    public function test_per_page_plafonne_a_50(): void
    {
        $this->getJson('/api/v1/admin/envois?per_page=51')->assertStatus(422)->assertJsonValidationErrors('per_page');
        $this->getJson('/api/v1/admin/envois?per_page=0')->assertStatus(422);
        $this->getJson('/api/v1/admin/envois?per_page=50')->assertOk();
    }

    public function test_recherche_par_envoi_et_par_client(): void
    {
        $awa = User::factory()->create(['prenom' => 'Awa', 'nom' => 'Dossou', 'email' => 'awa@exemple.fr']);
        $koffi = User::factory()->create(['prenom' => 'Koffi', 'nom' => 'Mensah', 'email' => 'koffi@autre.fr']);
        Envoi::factory()->for($awa)->create(['numero_suivi' => 'FM2026110001', 'destinataire_ville' => 'Cotonou']);
        Envoi::factory()->for($koffi)->create(['numero_suivi' => 'FM2026110002', 'destinataire_ville' => 'Parakou']);

        $this->getJson('/api/v1/admin/envois?search=fm2026110001')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/admin/envois?search=parak')->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.client.prenom', 'Koffi');
        $this->getJson('/api/v1/admin/envois?search=DOSSOU')->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.client.prenom', 'Awa');
        $this->getJson('/api/v1/admin/envois?search=autre.fr')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/admin/envois?search=%25')->assertJsonCount(0, 'data.items');
        $this->getJson('/api/v1/admin/envois?search=introuvable')->assertJsonCount(0, 'data.items');
    }

    public function test_filtres(): void
    {
        $a = User::factory()->create();
        Envoi::factory()->for($a)->create(['statut' => 'LIVRE', 'statut_paiement' => 'PAYE', 'mode_livraison' => 'URGENTE', 'created_at' => '2026-03-10 10:00:00']);
        Envoi::factory()->create(['statut' => 'EN_TRANSIT', 'statut_paiement' => 'EN_ATTENTE', 'mode_livraison' => 'EXPRESS', 'created_at' => '2026-05-10 10:00:00']);

        $this->getJson('/api/v1/admin/envois?statut=LIVRE')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/admin/envois?statut_paiement=EN_ATTENTE')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/admin/envois?mode_livraison=URGENTE')->assertJsonCount(1, 'data.items');
        $this->getJson("/api/v1/admin/envois?user_id={$a->id}")->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/admin/envois?date_debut=2026-04-01')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/admin/envois?date_fin=2026-04-01')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/admin/envois?statut=LIVRE&mode_livraison=EXPRESS')->assertJsonCount(0, 'data.items');
    }

    public function test_validation_des_parametres(): void
    {
        foreach (['statut=NIMPORTE', 'statut_paiement=X', 'mode_livraison=BATEAU', 'date_debut=hier', 'tri=password', 'ordre=sideways', 'user_id=abc', 'date_debut=2026-05-01&date_fin=2026-04-01'] as $qs) {
            $this->getJson('/api/v1/admin/envois?'.$qs)->assertStatus(422);
        }
    }

    public function test_tri_sur_liste_blanche(): void
    {
        Envoi::factory()->create(['prix_total' => 30]);
        Envoi::factory()->create(['prix_total' => 10]);
        Envoi::factory()->create(['prix_total' => 20]);

        $prix = fn (string $qs) => collect($this->getJson('/api/v1/admin/envois?'.$qs)->json('data.items'))->pluck('prix_total')->all();

        $this->assertSame([10, 20, 30], $prix('tri=prix_total&ordre=asc'));
        $this->assertSame([30, 20, 10], $prix('tri=prix_total&ordre=desc'));
    }

    public function test_detail_avec_client_lignes_historique_et_timeline(): void
    {
        $client = User::factory()->create(['email' => 'client@exemple.fr']);
        $admin = User::factory()->admin()->create(['prenom' => 'Jean', 'nom' => 'Admin']);
        $envoi = Envoi::factory()->for($client)->create(['statut' => 'EN_TRANSIT']);
        LigneEnvoi::create(['envoi_id' => $envoi->id, 'categorie_produit' => 'DOCUMENT', 'quantite' => 1, 'poids_unitaire' => 1, 'poids_total' => 1, 'prix_unitaire' => 10, 'prix_total' => 10]);
        EnvoiLog::create(['envoi_id' => $envoi->id, 'admin_id' => $admin->id, 'action' => 'Changement de statut', 'ancienne_valeur' => 'CONFIRMEE', 'nouvelle_valeur' => 'EN_TRANSIT']);
        $admin->delete();

        $r = $this->getJson("/api/v1/admin/envois/{$envoi->id}")->assertOk()
            ->assertJsonPath('data.client.email', 'client@exemple.fr')
            ->assertJsonCount(1, 'data.lignes')
            ->assertJsonPath('data.logs.0.admin.nom', 'Jean Admin')
            ->assertJsonPath('data.logs.0.admin.supprime', true)
            ->assertJsonStructure(['data' => ['timeline', 'destinataire_telephone', 'destinataire_adresse']]);

        foreach (['password', 'remember_token', 'role'] as $interdit) {
            $this->assertStringNotContainsString($interdit, $r->getContent());
        }
    }

    public function test_detail_introuvable_ou_id_non_numerique(): void
    {
        $this->getJson('/api/v1/admin/envois/99999')->assertStatus(404)->assertJsonPath('success', false);
        $this->getJson('/api/v1/admin/envois/abc')->assertStatus(404);
    }
}
