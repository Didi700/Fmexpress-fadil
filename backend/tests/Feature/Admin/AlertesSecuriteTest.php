<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class AlertesSecuriteTest extends TestCase
{
    use RefreshDatabase;

    private User $super;

    protected function setUp(): void
    {
        parent::setUp();
        $this->super = User::factory()->superAdmin()->create();
        $this->travelTo(now()->startOfMinute());
    }

    private function ligne(string $evenement, array $attributs = []): ActivityLog
    {
        return ActivityLog::forceCreate(array_merge([
            'evenement' => $evenement, 'gravite' => 'INFO', 'ip' => '203.0.113.5', 'created_at' => now()->subHour(),
        ], $attributs));
    }

    /** @return list<array<string, mixed>> */
    private function alertes(string $query = ''): array
    {
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->super);

        return $this->getJson('/api/v1/admin/security/alerts'.$query)->assertOk()->json('data.items');
    }

    /** @return list<array<string, mixed>> */
    private function regle(string $regle): array
    {
        return array_values(array_filter($this->alertes(), fn ($a) => $a['regle'] === $regle));
    }

    private function echecs(int $n, array $attributs = [], int $espacementSecondes = 30): void
    {
        foreach (range(0, $n - 1) as $i) {
            $this->ligne(ActivityLog::LOGIN_FAILED, array_merge([
                'email_saisi' => 'victime@example.com', 'ip' => '198.51.100.'.($i + 1), 'created_at' => now()->subHour()->addSeconds($i * $espacementSecondes),
            ], $attributs));
        }
    }

    // ---------- Règle 1 : échecs de connexion ----------

    public function test_cinq_echecs_pour_le_meme_email_en_dix_minutes(): void
    {
        $this->echecs(5);

        $a = $this->regle('ECHECS_CONNEXION');
        $this->assertCount(1, $a);
        $this->assertSame(['type' => 'email', 'valeur' => 'victime@example.com'], $a[0]['sujet']);
        $this->assertSame(5, $a[0]['nombre']);
    }

    public function test_quatre_echecs_ne_declenchent_rien(): void
    {
        $this->echecs(4);
        $this->assertSame([], $this->regle('ECHECS_CONNEXION'));
    }

    public function test_echecs_trop_espaces_ne_declenchent_rien(): void
    {
        $this->echecs(5, espacementSecondes: 181);   // 5 échecs étalés sur plus de 12 minutes
        $this->assertSame([], $this->regle('ECHECS_CONNEXION'));
    }

    public function test_cinq_echecs_de_la_meme_ip_avec_des_emails_differents(): void
    {
        foreach (range(1, 5) as $i) {
            $this->ligne(ActivityLog::LOGIN_FAILED, ['email_saisi' => "u{$i}@example.com", 'ip' => '192.0.2.77', 'created_at' => now()->subHour()->addSeconds($i * 20)]);
        }

        $a = $this->regle('ECHECS_CONNEXION');
        $this->assertCount(1, $a);
        $this->assertSame(['type' => 'ip', 'valeur' => '192.0.2.77'], $a[0]['sujet']);
        $this->assertSame('192.0.2.77', $a[0]['ip']);
    }

    public function test_dedoublonnage_une_alerte_par_rafale_et_identifiant_stable(): void
    {
        $this->echecs(12, espacementSecondes: 20);   // une seule rafale de 12 échecs en 4 minutes

        $premiere = $this->regle('ECHECS_CONNEXION');
        $this->assertCount(1, $premiere);
        $this->assertSame(12, $premiere[0]['nombre']);

        $seconde = $this->regle('ECHECS_CONNEXION');   // relecture : mêmes alertes, mêmes identifiants
        $this->assertSame($premiere[0]['id'], $seconde[0]['id']);
        $this->assertCount(1, $seconde);

        // Un nouvel échec dans la même rafale ne crée pas de nouvelle alerte et ne change pas l'identifiant.
        $this->ligne(ActivityLog::LOGIN_FAILED, ['email_saisi' => 'victime@example.com', 'created_at' => now()->subHour()->addMinutes(5)]);
        $apres = $this->regle('ECHECS_CONNEXION');
        $this->assertCount(1, $apres);
        $this->assertSame($premiere[0]['id'], $apres[0]['id']);
    }

    public function test_deux_rafales_distinctes_donnent_deux_alertes(): void
    {
        $this->echecs(5);
        foreach (range(0, 4) as $i) {
            $this->ligne(ActivityLog::LOGIN_FAILED, ['email_saisi' => 'victime@example.com', 'ip' => '192.0.2.'.($i + 1), 'created_at' => now()->subMinutes(20)->addSeconds($i * 10)]);
        }

        $ids = array_column($this->regle('ECHECS_CONNEXION'), 'id');
        $this->assertCount(2, $ids);
        $this->assertCount(2, array_unique($ids));
    }

    public function test_seuil_configurable(): void
    {
        config(['fmexpress.activite.alertes.echecs_connexion.seuil' => 3]);
        $this->echecs(3);

        $this->assertCount(1, $this->regle('ECHECS_CONNEXION'));
    }

    // ---------- Règle 2 : connexion admin inhabituelle ----------

    public function test_jamais_d_alerte_a_la_premiere_connexion(): void
    {
        $admin = User::factory()->admin()->create();
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'ip' => '198.51.100.9', 'pays' => 'FR']);

        $this->assertSame([], $this->regle('CONNEXION_ADMIN_INHABITUELLE'));
    }

    public function test_nouvelle_ip_dans_un_pays_connu_est_un_avertissement(): void
    {
        $admin = User::factory()->admin()->create();
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'ip' => '198.51.100.9', 'pays' => 'FR', 'created_at' => now()->subDays(3)]);
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'ip' => '198.51.100.10', 'pays' => 'FR', 'created_at' => now()->subHour()]);

        $a = $this->regle('CONNEXION_ADMIN_INHABITUELLE');
        $this->assertCount(1, $a);
        $this->assertSame('WARNING', $a[0]['gravite']);
        $this->assertTrue($a[0]['nouvelle_ip']);
        $this->assertFalse($a[0]['nouveau_pays']);
        $this->assertSame($admin->id, $a[0]['sujet']['id']);
    }

    public function test_nouveau_pays_est_une_alerte(): void
    {
        $admin = User::factory()->superAdmin()->create();
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'ip' => '198.51.100.9', 'pays' => 'FR', 'created_at' => now()->subDays(3)]);
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'ip' => '192.0.2.50', 'pays' => 'BJ']);

        $a = $this->regle('CONNEXION_ADMIN_INHABITUELLE');
        $this->assertCount(1, $a);
        $this->assertSame('ALERT', $a[0]['gravite']);
        $this->assertTrue($a[0]['nouveau_pays']);
        $this->assertSame('BJ', $a[0]['pays']);
    }

    public function test_ip_et_pays_deja_vus_ne_declenchent_rien_et_une_nouvelle_ip_n_alerte_qu_une_fois(): void
    {
        $admin = User::factory()->admin()->create();
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'ip' => '198.51.100.9', 'pays' => 'FR', 'created_at' => now()->subDays(3)]);
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'ip' => '198.51.100.9', 'pays' => 'FR', 'created_at' => now()->subHours(5)]);
        $this->assertSame([], $this->regle('CONNEXION_ADMIN_INHABITUELLE'));

        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'ip' => '198.51.100.77', 'pays' => 'FR', 'created_at' => now()->subHours(2)]);
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'ip' => '198.51.100.77', 'pays' => 'FR', 'created_at' => now()->subHour()]);   // même nouvelle IP : plus nouvelle
        $this->assertCount(1, $this->regle('CONNEXION_ADMIN_INHABITUELLE'));
    }

    public function test_pays_inconnu_n_est_pas_un_nouveau_pays_et_les_clients_sont_ignores(): void
    {
        $admin = User::factory()->admin()->create();
        $client = User::factory()->create();
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'ip' => '198.51.100.9', 'pays' => 'FR', 'created_at' => now()->subDays(3)]);
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'ip' => '198.51.100.9', 'pays' => null]);   // géolocalisation pas encore faite
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $client->id, 'ip' => '198.51.100.1', 'pays' => 'FR', 'created_at' => now()->subDays(3)]);
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $client->id, 'ip' => '192.0.2.1', 'pays' => 'US']);

        $this->assertSame([], $this->regle('CONNEXION_ADMIN_INHABITUELLE'));
    }

    public function test_connexion_ancienne_hors_periode_n_est_pas_signalee_mais_compte_comme_deja_vue(): void
    {
        $admin = User::factory()->admin()->create();
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'ip' => '198.51.100.9', 'pays' => 'FR', 'created_at' => now()->subDays(10)]);
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'ip' => '192.0.2.50', 'pays' => 'BJ', 'created_at' => now()->subDays(5)]);   // hors période de 24 h
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'ip' => '192.0.2.50', 'pays' => 'BJ']);                                          // déjà vue

        $this->assertSame([], $this->regle('CONNEXION_ADMIN_INHABITUELLE'));
        $this->assertCount(1, array_filter($this->alertes('?heures=720'), fn ($a) => $a['regle'] === 'CONNEXION_ADMIN_INHABITUELLE'));
    }

    // ---------- Règle 3 : création / suppression d'admin ----------

    public function test_creation_et_suppression_d_admin_produisent_une_alerte_chacune(): void
    {
        Sanctum::actingAs($this->super);
        $id = $this->postJson('/api/v1/admin/admins', [
            'prenom' => 'Nou', 'nom' => 'Veau', 'email' => 'nouveau@fmexpress.test', 'telephone' => '0600000000',
            'password' => 'unmotdepasse1', 'password_confirmation' => 'unmotdepasse1', 'role' => 'ADMIN',
        ])->assertCreated()->json('data.id');
        $this->deleteJson("/api/v1/admin/admins/{$id}")->assertOk();

        $a = $this->regle('GESTION_ADMINS');
        $this->assertCount(2, $a);
        $this->assertEqualsCanonicalizing(['CREATION', 'SUPPRESSION'], array_column($a, 'action'));
        $this->assertSame('ALERT', $a[0]['gravite']);
        $this->assertSame($this->super->id, $a[0]['acteur_id']);
        $this->assertSame($id, $a[0]['sujet']['id']);
        $this->assertSame(array_column($a, 'id'), array_column($this->regle('GESTION_ADMINS'), 'id'));   // identifiants stables
    }

    // ---------- Règle 4 : refus 403 répétés ----------

    public function test_dix_refus_403_d_un_meme_compte_en_dix_minutes(): void
    {
        $client = User::factory()->create(['email' => 'curieux@example.com']);
        foreach (range(0, 9) as $i) {
            $this->ligne(ActivityLog::ACCESS_DENIED, ['user_id' => $client->id, 'statut_http' => 403, 'created_at' => now()->subHour()->addMinutes($i)]);
        }

        $a = $this->regle('REFUS_403_REPETES');
        $this->assertCount(1, $a);
        $this->assertSame(10, $a[0]['nombre']);
        $this->assertSame('curieux@example.com', $a[0]['sujet']['email']);
    }

    public function test_neuf_refus_ne_declenchent_rien_et_les_comptes_ne_s_additionnent_pas(): void
    {
        $a = User::factory()->create();
        $b = User::factory()->create();
        foreach (range(0, 8) as $i) {
            $this->ligne(ActivityLog::ACCESS_DENIED, ['user_id' => $a->id, 'created_at' => now()->subHour()->addMinutes($i % 9)]);
        }
        foreach (range(0, 8) as $i) {
            $this->ligne(ActivityLog::ACCESS_DENIED, ['user_id' => $b->id, 'created_at' => now()->subHour()->addMinutes($i % 9)]);
        }

        $this->assertSame([], $this->regle('REFUS_403_REPETES'));
    }

    public function test_une_rafale_dedoublonnee_par_le_middleware_est_comptee(): void
    {
        $client = User::factory()->create();

        foreach (range(1, 10) as $i) {
            $this->app['auth']->forgetGuards();
            Sanctum::actingAs($client);
            $this->getJson('/api/v1/admin/dashboard')->assertStatus(403);   // même chemin, même minute : 1 seule ligne
        }

        $ligne = ActivityLog::where('evenement', ActivityLog::ACCESS_DENIED)->where('user_id', $client->id)->sole();
        $this->assertSame(10, (int) $ligne->occurrences);

        $a = $this->regle('REFUS_403_REPETES');
        $this->assertCount(1, $a);
        $this->assertSame(10, $a[0]['nombre']);
    }

    // ---------- Transversal ----------

    public function test_regle_desactivable_par_configuration(): void
    {
        config(['fmexpress.activite.alertes.echecs_connexion.actif' => false]);
        $this->echecs(8);

        $this->assertSame([], $this->regle('ECHECS_CONNEXION'));
    }

    public function test_une_alerte_est_une_information_sans_aucun_blocage(): void
    {
        $this->echecs(6);
        $victime = User::factory()->create(['email' => 'victime@example.com', 'password' => 'password123']);
        $victime->createToken('mobile');

        $this->assertNotEmpty($this->regle('ECHECS_CONNEXION'));

        $this->assertNull($victime->fresh()->deleted_at);
        $this->assertSame(1, $victime->tokens()->count());
        $this->app['auth']->forgetGuards();
        $this->postJson('/api/v1/auth/login', ['email' => 'victime@example.com', 'password' => 'password123'])->assertOk();

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->super);
        $r = $this->getJson('/api/v1/admin/security/alerts')->assertOk();
        $this->assertStringContainsString('aucun blocage automatique', $r->json('data.avertissement'));
    }

    public function test_attribution_quand_un_pays_est_renvoye_sinon_null(): void
    {
        Sanctum::actingAs($this->super);
        $this->assertNull($this->getJson('/api/v1/admin/security/alerts')->json('data.attribution'));

        $admin = User::factory()->admin()->create();
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'pays' => 'FR', 'created_at' => now()->subDays(3)]);
        $this->ligne(ActivityLog::LOGIN_SUCCESS, ['user_id' => $admin->id, 'ip' => '192.0.2.50', 'pays' => 'BJ']);

        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($this->super);
        $this->assertSame('IP Geolocation by DB-IP', $this->getJson('/api/v1/admin/security/alerts')->json('data.attribution.texte'));
    }

    public function test_periode_validee(): void
    {
        Sanctum::actingAs($this->super);
        $this->getJson('/api/v1/admin/security/alerts?heures=0')->assertStatus(422);
        $this->getJson('/api/v1/admin/security/alerts?heures=100000')->assertStatus(422);
    }
}
