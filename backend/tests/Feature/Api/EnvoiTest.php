<?php

namespace Tests\Feature\Api;

use App\Models\Envoi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class EnvoiTest extends TestCase
{
    use RefreshDatabase;

    private function envoiValide(array $surcharge = []): array
    {
        return array_merge([
            'expediteur_ville' => 'Paris', 'expediteur_adresse' => '1 rue X', 'expediteur_code_postal' => '75001',
            'destinataire_nom' => 'Koffi Mensah', 'destinataire_telephone' => '+22997000000',
            'destinataire_adresse' => 'Haie Vive', 'destinataire_ville' => 'Cotonou',
            'mode_livraison' => 'EXPRESS',
            'articles' => [['categorie' => 'STANDARD', 'quantite' => 1, 'poids' => 10]],
        ], $surcharge);
    }

    public function test_creation_recalcule_le_prix_cote_serveur(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $r = $this->postJson('/api/v1/envois', $this->envoiValide([
            'prix_total' => 1, 'prix_base' => 1, 'statut' => 'LIVRE', 'statut_paiement' => 'PAYE', 'user_id' => 999,
        ]));

        $r->assertCreated()
            ->assertJsonPath('data.prix_total', 150)
            ->assertJsonPath('data.statut', 'EN_ATTENTE_CONFIRMATION')
            ->assertJsonPath('data.statut_paiement', 'EN_ATTENTE');
        $this->assertMatchesRegularExpression('/^FM\d{6}\d{4}$/', $r->json('data.numero_suivi'));
        $this->assertSame(12, strlen($r->json('data.numero_suivi')));
    }

    public function test_assurance_sans_valeur_declaree_donne_422(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/envois', $this->envoiValide(['assurance' => true]))
            ->assertStatus(422)->assertJsonValidationErrors('valeur_declaree');

        $this->postJson('/api/v1/envois', $this->envoiValide(['assurance' => true, 'valeur_declaree' => 0]))
            ->assertStatus(422);

        $this->postJson('/api/v1/envois', $this->envoiValide(['assurance' => true, 'valeur_declaree' => 500]))
            ->assertCreated()->assertJsonPath('data.prix_assurance', 10)->assertJsonPath('data.prix_total', 160);
    }

    public function test_simulation_ne_cree_rien(): void
    {
        Sanctum::actingAs(User::factory()->create());

        $this->postJson('/api/v1/envois/simulation', [
            'mode_livraison' => 'URGENTE', 'assurance' => true, 'valeur_declaree' => 500,
            'articles' => [['categorie' => 'STANDARD', 'quantite' => 1, 'poids' => 10]],
        ])->assertOk()->assertJsonPath('data.prix_total', 235);

        $this->assertSame(0, Envoi::count());
    }

    public function test_un_client_ne_voit_que_ses_envois(): void
    {
        $moi = User::factory()->create();
        $autre = User::factory()->create();
        $mien = Envoi::factory()->for($moi)->create();
        $sien = Envoi::factory()->for($autre)->create();

        Sanctum::actingAs($moi);

        $this->getJson('/api/v1/envois')->assertOk()
            ->assertJsonCount(1, 'data.items')->assertJsonPath('data.items.0.id', $mien->id);
        $this->getJson("/api/v1/envois/{$mien->id}")->assertOk()->assertJsonStructure(['data' => ['timeline']]);
        $this->getJson("/api/v1/envois/{$sien->id}")->assertStatus(404);
    }

    public function test_resource_n_expose_aucun_champ_interne(): void
    {
        $moi = User::factory()->create();
        $envoi = Envoi::factory()->for($moi)->create();
        Sanctum::actingAs($moi);

        $data = $this->getJson("/api/v1/envois/{$envoi->id}")->json('data');

        foreach (['user_id', 'type_colis', 'photo_colis_1', 'longueur_cm', 'user'] as $champ) {
            $this->assertArrayNotHasKey($champ, $data);
        }
    }

    public function test_filtres_recherche_et_validation(): void
    {
        $moi = User::factory()->create();
        Envoi::factory()->for($moi)->create(['destinataire_ville' => 'Cotonou', 'statut' => 'LIVRE']);
        Envoi::factory()->for($moi)->create(['destinataire_ville' => 'Parakou']);
        Sanctum::actingAs($moi);

        $this->getJson('/api/v1/envois?search=parak')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/envois?statut=LIVRE')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/envois?search=%25')->assertJsonCount(0, 'data.items');
        $this->getJson('/api/v1/envois?statut=NIMPORTE')->assertStatus(422);
        $this->getJson('/api/v1/envois?date_debut=pasunedate')->assertStatus(422);
    }

    public function test_admin_et_anonyme_refuses(): void
    {
        $this->getJson('/api/v1/envois')->assertStatus(401);

        Sanctum::actingAs(User::factory()->admin()->create());
        $this->getJson('/api/v1/envois')->assertStatus(403)->assertJsonPath('success', false);
        $this->postJson('/api/v1/envois', $this->envoiValide())->assertStatus(403);
    }

    public function test_dashboard_exclut_les_annules_des_depenses(): void
    {
        $moi = User::factory()->create();
        Envoi::factory()->for($moi)->create(['prix_total' => 100]);
        Envoi::factory()->for($moi)->create(['prix_total' => 50, 'statut' => 'ANNULEE']);
        Sanctum::actingAs($moi);

        $this->getJson('/api/v1/dashboard')->assertOk()
            ->assertJsonPath('data.stats.total_envois', 2)
            ->assertJsonPath('data.stats.total_depense', 100);
    }
}
