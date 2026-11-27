<?php

namespace Tests\Feature\Admin;

use App\Models\Envoi;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ClientsAdminTest extends TestCase
{
    use RefreshDatabase;

    public function test_acces_reserve_aux_admins(): void
    {
        $this->getJson('/api/v1/admin/clients')->assertStatus(401);

        Sanctum::actingAs(User::factory()->create());
        $this->getJson('/api/v1/admin/clients')->assertStatus(403);
        $this->getJson('/api/v1/admin/clients/1')->assertStatus(403);
    }

    public function test_liste_exclut_les_admins_et_calcule_totaux(): void
    {
        $awa = User::factory()->create(['prenom' => 'Awa', 'email' => 'awa@x.fr']);
        User::factory()->create(['prenom' => 'Zoe']); // sans envoi
        User::factory()->admin()->create();
        User::factory()->superAdmin()->create();
        Envoi::factory()->for($awa)->create(['prix_total' => 100]);
        Envoi::factory()->for($awa)->create(['prix_total' => 50]);
        Envoi::factory()->for($awa)->create(['prix_total' => 999, 'statut' => 'ANNULEE']);
        Sanctum::actingAs(User::factory()->admin()->create());

        $r = $this->getJson('/api/v1/admin/clients?tri=total_depense&ordre=desc')->assertOk()
            ->assertJsonPath('data.meta.total', 2)
            ->assertJsonPath('data.items.0.email', 'awa@x.fr')
            ->assertJsonPath('data.items.0.envois_count', 3)
            ->assertJsonPath('data.items.0.total_depense', 150)   // hors annulés
            ->assertJsonPath('data.items.1.envois_count', 0)
            ->assertJsonPath('data.items.1.total_depense', 0);

        foreach (['password', 'remember_token', 'role'] as $interdit) {
            $this->assertStringNotContainsString($interdit, $r->getContent());
        }
    }

    public function test_recherche_tri_et_pagination(): void
    {
        User::factory()->create(['prenom' => 'Awa', 'nom' => 'Dossou', 'email' => 'awa@x.fr', 'telephone' => '0611111111']);
        User::factory()->create(['prenom' => 'Koffi', 'nom' => 'Mensah', 'email' => 'koffi@y.fr', 'telephone' => '0622222222']);
        User::factory()->count(12)->create();
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson('/api/v1/admin/clients?search=dossou')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/admin/clients?search=KOFFI@Y')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/admin/clients?search=0622222')->assertJsonCount(1, 'data.items');
        $this->getJson('/api/v1/admin/clients?search=%25')->assertJsonCount(0, 'data.items');
        $this->getJson('/api/v1/admin/clients')->assertJsonCount(10, 'data.items')->assertJsonPath('data.meta.total', 14);
        $this->getJson('/api/v1/admin/clients?per_page=5&page=3')->assertJsonCount(4, 'data.items');

        $noms = collect($this->getJson('/api/v1/admin/clients?tri=nom&ordre=asc&per_page=50')->json('data.items'))->pluck('nom')->all();
        $tries = $noms;
        sort($tries, SORT_STRING | SORT_FLAG_CASE);
        $this->assertSame(array_map('mb_strtolower', $tries), array_map('mb_strtolower', $noms));
    }

    public function test_validation_des_parametres(): void
    {
        Sanctum::actingAs(User::factory()->admin()->create());

        foreach (['tri=password', 'ordre=x', 'per_page=51', 'per_page=0'] as $qs) {
            $this->getJson('/api/v1/admin/clients?'.$qs)->assertStatus(422);
        }
    }

    public function test_detail_avec_panier_moyen(): void
    {
        $client = User::factory()->create();
        Envoi::factory()->for($client)->create(['prix_total' => 100, 'statut_paiement' => 'PAYE']);
        Envoi::factory()->for($client)->create(['prix_total' => 50, 'statut_paiement' => 'EN_ATTENTE']);
        Envoi::factory()->for($client)->create(['prix_total' => 400, 'statut' => 'ANNULEE', 'statut_paiement' => 'REMBOURSE']);
        Envoi::factory()->create(['prix_total' => 7000]); // autre client
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson("/api/v1/admin/clients/{$client->id}")->assertOk()
            ->assertJsonPath('data.stats.total_envois', 3)
            ->assertJsonPath('data.stats.envois_hors_annules', 2)
            ->assertJsonPath('data.stats.ca_potentiel', 150)
            ->assertJsonPath('data.stats.ca_encaisse', 100)
            ->assertJsonPath('data.stats.panier_moyen', 75)       // 150 / 2
            ->assertJsonPath('data.envois.meta.total', 3)
            ->assertJsonCount(3, 'data.envois.items');
    }

    public function test_panier_moyen_arrondi_et_zero_sans_envoi(): void
    {
        $client = User::factory()->create();
        Envoi::factory()->for($client)->count(3)->sequence(['prix_total' => 10], ['prix_total' => 10], ['prix_total' => 10.01])->create();
        $vide = User::factory()->create();
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson("/api/v1/admin/clients/{$client->id}")->assertJsonPath('data.stats.panier_moyen', 10);
        $this->getJson("/api/v1/admin/clients/{$vide->id}")->assertOk()
            ->assertJsonPath('data.stats.panier_moyen', 0)
            ->assertJsonPath('data.stats.dernier_envoi', null)
            ->assertJsonCount(0, 'data.envois.items');
    }

    public function test_detail_404_pour_un_admin_ou_un_inconnu(): void
    {
        $autreAdmin = User::factory()->admin()->create();
        Sanctum::actingAs(User::factory()->admin()->create());

        $this->getJson("/api/v1/admin/clients/{$autreAdmin->id}")->assertStatus(404);
        $this->getJson('/api/v1/admin/clients/99999')->assertStatus(404);
    }
}
