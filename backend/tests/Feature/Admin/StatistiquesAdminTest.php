<?php

namespace Tests\Feature\Admin;

use App\Models\Envoi;
use App\Models\LigneEnvoi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class StatistiquesAdminTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $this->travelTo('2026-11-15 12:00:00');
        Sanctum::actingAs(User::factory()->admin()->create());
    }

    private function envoi(string $date, float $prix, string $statut = 'EN_TRANSIT', string $paiement = 'PAYE', ?User $client = null, array $extra = []): Envoi
    {
        $envoi = Envoi::factory()->for($client ?? User::factory()->create())->create([
            'created_at' => $date, 'prix_total' => $prix, 'statut' => $statut, 'statut_paiement' => $paiement,
        ] + $extra);

        return $envoi;
    }

    public function test_acces_reserve_aux_admins(): void
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs(User::factory()->create());

        $this->getJson('/api/v1/admin/statistiques')->assertStatus(403);
    }

    public function test_periode_par_defaut_12_mois_et_mois_vides_a_zero(): void
    {
        $this->envoi('2026-03-10 10:00:00', 100);
        $this->envoi('2026-03-20 10:00:00', 50, paiement: 'EN_ATTENTE');
        $this->envoi('2025-12-31 23:30:00', 10);          // dernier jour de décembre
        $this->envoi('2025-10-31 12:00:00', 999);          // hors période (avant nov. 2025)

        $r = $this->getJson('/api/v1/admin/statistiques')->assertOk()
            ->assertJsonPath('data.periode.mois_debut', '2025-12')
            ->assertJsonPath('data.periode.mois_fin', '2026-11')
            ->assertJsonCount(12, 'data.revenus_par_mois');

        $mois = collect($r->json('data.revenus_par_mois'))->keyBy('mois');

        $this->assertSame('12/2025', $mois['2025-12']['label']);
        $this->assertSame(1, $mois['2025-12']['nombre_envois']);
        $this->assertEquals(10, $mois['2025-12']['ca_potentiel']);
        $this->assertSame(2, $mois['2026-03']['nombre_envois']);
        $this->assertEquals(150, $mois['2026-03']['ca_potentiel']);
        $this->assertEquals(100, $mois['2026-03']['ca_encaisse']);   // 50 en attente exclus
        foreach (['2026-01', '2026-02', '2026-04', '2026-11'] as $vide) {
            $this->assertSame(0, $mois[$vide]['nombre_envois'], $vide);
            $this->assertEquals(0, $mois[$vide]['ca_potentiel'], $vide);
            $this->assertEquals(0, $mois[$vide]['ca_encaisse'], $vide);
        }
        $this->assertSame(['2025-12', '2026-01'], collect($r->json('data.revenus_par_mois'))->pluck('mois')->take(2)->all());
    }

    public function test_les_annules_sont_exclus_du_potentiel_et_les_rembourses_de_l_encaisse(): void
    {
        $this->envoi('2026-05-10 10:00:00', 100);
        $this->envoi('2026-05-11 10:00:00', 300, 'ANNULEE', 'REMBOURSE');
        $this->envoi('2026-05-12 10:00:00', 40, 'ANNULEE', 'PAYE');       // annulé mais « payé » : encaissé le compte
        Sanctum::actingAs(User::factory()->admin()->create());

        $mai = collect($this->getJson('/api/v1/admin/statistiques?mois_debut=2026-05&mois_fin=2026-05')->json('data.revenus_par_mois'))->first();

        $this->assertSame('2026-05', $mai['mois']);
        $this->assertSame(1, $mai['nombre_envois']);
        $this->assertEquals(100, $mai['ca_potentiel']);
        $this->assertEquals(140, $mai['ca_encaisse']);
    }

    public function test_globaux_et_panier_moyen(): void
    {
        $this->envoi('2025-01-10 10:00:00', 100, extra: ['poids_kg' => 2]);   // ancien : compte dans les globaux
        $this->envoi('2026-05-10 10:00:00', 50, extra: ['poids_kg' => 3]);
        $this->envoi('2026-05-11 10:00:00', 900, 'ANNULEE', 'REMBOURSE', extra: ['poids_kg' => 50]);

        $g = $this->getJson('/api/v1/admin/statistiques')->assertOk()->json('data.globaux');

        $this->assertSame(3, $g['total_envois']);
        $this->assertSame(1, $g['envois_annules']);
        $this->assertSame(3, $g['total_clients']);
        $this->assertEquals(150, $g['ca_encaisse']);
        $this->assertEquals(150, $g['ca_potentiel']);
        $this->assertEquals(5, $g['poids_total_kg']);
        $this->assertEquals(75, $g['panier_moyen']);
    }

    public function test_globaux_a_zero_sans_donnee(): void
    {
        $r = $this->getJson('/api/v1/admin/statistiques')->assertOk();

        $this->assertEquals(0, $r->json('data.globaux.panier_moyen'));
        $this->assertEquals(0, $r->json('data.globaux.ca_potentiel'));
        $this->assertCount(12, $r->json('data.revenus_par_mois'));
        $this->assertSame([], $r->json('data.par_categorie'));
        $this->assertSame([], $r->json('data.top_clients'));
    }

    public function test_repartitions_par_statut_et_mode_completes_a_zero(): void
    {
        $this->envoi('2026-05-10 10:00:00', 100, 'LIVRE', extra: ['mode_livraison' => 'URGENTE']);
        $this->envoi('2026-05-11 10:00:00', 50, 'LIVRE');
        $this->envoi('2025-01-01 10:00:00', 70, 'LIVRE');   // hors période

        $d = $this->getJson('/api/v1/admin/statistiques')->json('data');

        $statuts = collect($d['par_statut']);
        $this->assertCount(count(config('fmexpress.statuts')), $statuts);
        $this->assertSame(2, $statuts->firstWhere('statut', 'LIVRE')['nombre']);
        $this->assertEquals(150, $statuts->firstWhere('statut', 'LIVRE')['total']);
        $this->assertSame(0, $statuts->firstWhere('statut', 'ANNULEE')['nombre']);

        $modes = collect($d['par_mode']);
        $this->assertSame(1, $modes->firstWhere('mode_livraison', 'URGENTE')['nombre']);
        $this->assertSame(1, $modes->firstWhere('mode_livraison', 'EXPRESS')['nombre']);
    }

    public function test_categories_et_top_clients_hors_annules(): void
    {
        $gros = User::factory()->create(['prenom' => 'Gros', 'nom' => 'Client']);
        $petit = User::factory()->create(['prenom' => 'Petit', 'nom' => 'Client']);
        $e1 = $this->envoi('2026-05-10 10:00:00', 300, client: $gros);
        $e2 = $this->envoi('2026-05-11 10:00:00', 20, client: $petit);
        $e3 = $this->envoi('2026-05-12 10:00:00', 5000, 'ANNULEE', 'REMBOURSE', client: $petit);
        foreach ([[$e1, 'ORDINATEUR_PORTABLE', 1, 300], [$e2, 'DOCUMENT', 2, 20], [$e3, 'CONSOLE_JEU', 1, 5000]] as [$e, $cat, $q, $prix]) {
            LigneEnvoi::create(['envoi_id' => $e->id, 'categorie_produit' => $cat, 'quantite' => $q, 'poids_unitaire' => 1, 'poids_total' => $q, 'prix_unitaire' => 1, 'prix_total' => $prix]);
        }

        $d = $this->getJson('/api/v1/admin/statistiques')->json('data');

        $this->assertSame(['ORDINATEUR_PORTABLE', 'DOCUMENT'], collect($d['par_categorie'])->pluck('categorie')->all());
        $this->assertSame('Ordinateur portable', $d['par_categorie'][0]['label']);
        $this->assertSame(2, $d['par_categorie'][1]['quantite']);

        $this->assertSame(['Gros Client', 'Petit Client'], collect($d['top_clients'])->pluck('nom')->all());
        $this->assertEquals(20, $d['top_clients'][1]['total']);   // l'envoi annulé de 5000 est exclu
        $this->assertArrayNotHasKey('password', $d['top_clients'][0]);
    }

    public function test_top_clients_limite_a_5(): void
    {
        foreach (range(1, 7) as $i) {
            $this->envoi('2026-05-10 10:00:00', 10 * $i);
        }

        $top = $this->getJson('/api/v1/admin/statistiques')->json('data.top_clients');

        $this->assertCount(5, $top);
        $this->assertEquals(70, $top[0]['total']);
    }

    public function test_validation_de_la_periode(): void
    {
        foreach ([
            'mois_debut=2026-13', 'mois_debut=2026-1', 'mois_debut=abc', 'mois_fin=26-05',
            'mois_debut=2026-06&mois_fin=2026-05',                // fin avant début
            'mois_debut=2024-01&mois_fin=2026-01',                // 25 mois
            'mois_debut=2020-01',                                  // jusqu'au mois courant : trop long
        ] as $qs) {
            $this->getJson('/api/v1/admin/statistiques?'.$qs)->assertStatus(422)->assertJsonPath('success', false);
        }

        $this->getJson('/api/v1/admin/statistiques?mois_debut=2024-12&mois_fin=2026-11')->assertOk()->assertJsonCount(24, 'data.revenus_par_mois');
        $this->getJson('/api/v1/admin/statistiques?mois_debut=2026-05&mois_fin=2026-05')->assertOk()->assertJsonCount(1, 'data.revenus_par_mois');
    }

    public function test_seul_mois_fin_donne_12_mois_se_terminant_a_cette_date(): void
    {
        $r = $this->getJson('/api/v1/admin/statistiques?mois_fin=2026-02')->assertOk();

        $this->assertSame('2025-03', $r->json('data.periode.mois_debut'));
        $this->assertSame('2026-02', $r->json('data.periode.mois_fin'));
    }
}
