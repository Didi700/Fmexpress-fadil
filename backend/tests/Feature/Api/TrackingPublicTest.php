<?php

namespace Tests\Feature\Api;

use App\Models\Envoi;
use App\Models\LigneEnvoi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class TrackingPublicTest extends TestCase
{
    use RefreshDatabase;

    private function envoi(array $attrs = []): Envoi
    {
        $client = User::firstWhere('email', 'secret@client.fr') ?? User::factory()->create(['email' => 'secret@client.fr']);
        $envoi = Envoi::factory()->for($client)->create(array_merge([
            'numero_suivi' => 'FM2026110001',
            'destinataire_nom' => 'Koffi Mensah',
            'destinataire_telephone' => '+22997123456',
            'destinataire_adresse' => 'Rue très précise 12',
            'expediteur_adresse' => '99 rue privée',
            'statut' => 'EN_TRANSIT',
        ], $attrs));

        LigneEnvoi::create([
            'envoi_id' => $envoi->id, 'categorie_produit' => 'TELEPHONE', 'quantite' => 1,
            'poids_unitaire' => 0.5, 'poids_total' => 0.5, 'prix_unitaire' => 60, 'prix_total' => 60,
        ]);

        return $envoi;
    }

    public function test_suivi_public_sans_authentification(): void
    {
        $this->envoi();

        $this->getJson('/api/v1/suivi/FM2026110001')
            ->assertOk()
            ->assertJsonPath('success', true)
            ->assertJsonPath('data.numero_suivi', 'FM2026110001')
            ->assertJsonPath('data.statut', 'EN_TRANSIT')
            ->assertJsonPath('data.destinataire.nom', 'Koffi M.')
            ->assertJsonPath('data.destinataire.ville', 'Cotonou')
            ->assertJsonPath('data.expediteur.ville', 'Paris');
    }

    public function test_aucune_donnee_sensible_n_est_exposee(): void
    {
        $this->envoi();

        $brut = $this->getJson('/api/v1/suivi/FM2026110001')->getContent();

        foreach (['secret@client.fr', '97123456', 'Rue très précise', '99 rue', 'Mensah', 'admin', 'prix', '75001', 'user_id'] as $interdit) {
            $this->assertStringNotContainsStringIgnoringCase($interdit, $brut, "Fuite : {$interdit}");
        }

        $data = $this->getJson('/api/v1/suivi/FM2026110001')->json('data');
        $this->assertSame(
            ['numero_suivi', 'statut', 'statut_label', 'mode_livraison', 'poids_kg', 'created_at', 'updated_at', 'expediteur', 'destinataire', 'articles', 'timeline'],
            array_keys($data),
        );
    }

    public function test_insensible_a_la_casse_et_aux_espaces(): void
    {
        $this->envoi();

        $this->getJson('/api/v1/suivi/fm2026110001')->assertOk();
        $this->getJson('/api/v1/suivi/%20FM2026110001%20')->assertOk();
    }

    public function test_anciens_numeros_de_8_a_12_chiffres_acceptes(): void
    {
        $this->envoi(['numero_suivi' => 'FM20251201']);
        $this->envoi(['numero_suivi' => 'FM2025120012']);

        $this->getJson('/api/v1/suivi/FM20251201')->assertOk();
        $this->getJson('/api/v1/suivi/FM2025120012')->assertOk();
    }

    public function test_404_uniforme_pour_inconnu_et_format_invalide(): void
    {
        $this->envoi();

        $reponses = collect(['FM2026119999', 'FM1234567', 'FM1234567890123', 'XX2026110001', 'FM20261100AB', "FM2026110001'--"])
            ->map(fn ($n) => $this->getJson('/api/v1/suivi/'.rawurlencode($n)));

        foreach ($reponses as $r) {
            $r->assertStatus(404);
        }
        $this->assertCount(1, $reponses->map(fn ($r) => $r->getContent())->unique());
        $reponses->first()->assertJsonPath('success', false)->assertJsonPath('data', null);
    }

    public function test_statut_annule_dans_la_timeline(): void
    {
        $this->envoi(['statut' => 'ANNULEE']);

        $timeline = $this->getJson('/api/v1/suivi/FM2026110001')->json('data.timeline');

        $this->assertSame('ANNULEE', end($timeline)['statut']);
        $this->assertFalse(collect($timeline)->contains(fn ($e) => $e['atteint'] && $e['statut'] === 'EN_TRANSIT'));
    }

    public function test_throttle_20_par_minute(): void
    {
        for ($i = 0; $i < 20; $i++) {
            $this->getJson('/api/v1/suivi/FM2026119999')->assertStatus(404);
        }

        $this->getJson('/api/v1/suivi/FM2026119999')->assertStatus(429)->assertJsonPath('success', false);
    }

    public function test_nom_abrege(): void
    {
        $s = app(\App\Services\TrackingService::class);

        $this->assertSame('Koffi M.', $s->nomAbrege('Koffi Mensah'));
        $this->assertSame('jean-paul D.', $s->nomAbrege('  jean-paul  de  dossou '));
        $this->assertSame('Awa', $s->nomAbrege('Awa'));
        $this->assertSame('Éric Ö.', $s->nomAbrege('Éric ödon'));
        $this->assertSame('', $s->nomAbrege('   '));
    }
}
