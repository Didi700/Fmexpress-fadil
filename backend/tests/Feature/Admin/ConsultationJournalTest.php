<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\User;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class ConsultationJournalTest extends TestCase
{
    use RefreshDatabase;

    private function ligne(array $attributs = []): ActivityLog
    {
        return ActivityLog::forceCreate(array_merge([
            'evenement' => ActivityLog::LOGIN_SUCCESS, 'gravite' => 'INFO', 'ip' => '203.0.113.5',
            'user_agent' => 'Mozilla/5.0 (Windows NT 10.0)', 'created_at' => now()->subHour(),
        ], $attributs));
    }

    private function superAdmin(): User
    {
        return tap(User::factory()->superAdmin()->create(), fn ($u) => Sanctum::actingAs($u));
    }

    /** @return list<int> */
    private function ids(string $query): array
    {
        return collect($this->getJson('/api/v1/admin/activity-logs?'.$query)->assertOk()->json('data.items'))->pluck('id')->all();
    }

    public function test_reserve_aux_super_admins(): void
    {
        $this->getJson('/api/v1/admin/activity-logs')->assertStatus(401);

        foreach ([User::factory()->create(), User::factory()->admin()->create()] as $user) {
            $this->app['auth']->forgetGuards();
            Sanctum::actingAs($user);
            $this->getJson('/api/v1/admin/activity-logs')->assertStatus(403);
            $this->getJson('/api/v1/admin/security/alerts')->assertStatus(403);
        }
    }

    public function test_pagination_plafonnee_a_50(): void
    {
        $this->superAdmin();
        foreach (range(1, 60) as $i) {
            $this->ligne(['email_saisi' => 'x@y.fr']);
        }

        $this->getJson('/api/v1/admin/activity-logs?per_page=51')->assertStatus(422);
        $r = $this->getJson('/api/v1/admin/activity-logs?per_page=50&email=x@y.fr')->assertOk();
        $this->assertCount(50, $r->json('data.items'));
        $this->assertSame(60, $r->json('data.meta.total'));
        $this->assertSame(2, $r->json('data.meta.last_page'));
    }

    public function test_filtres(): void
    {
        $this->superAdmin();
        $client = User::factory()->create();

        $a = $this->ligne(['user_id' => $client->id, 'ip' => '198.51.100.1', 'pays' => 'FR', 'gravite' => 'INFO', 'evenement' => ActivityLog::LOGIN_SUCCESS, 'created_at' => '2026-03-10 12:00:00']);
        $b = $this->ligne(['email_saisi' => 'cible@example.com', 'ip' => '198.51.100.2', 'pays' => 'BJ', 'gravite' => 'WARNING', 'evenement' => ActivityLog::LOGIN_FAILED, 'user_agent' => 'okhttp/4.12.0', 'created_at' => '2026-03-12 08:00:00']);
        $c = $this->ligne(['ip' => '198.51.100.3', 'pays' => 'FR', 'gravite' => 'ALERT', 'evenement' => ActivityLog::ADMIN_CREATED, 'user_agent' => 'App/1 CFNetwork/1494 Darwin/23', 'created_at' => '2026-03-14 23:30:00']);
        $d = $this->ligne(['ip' => '198.51.100.4', 'user_agent' => null, 'evenement' => ActivityLog::LOGOUT, 'created_at' => '2026-03-16 10:00:00']);
        $e = $this->ligne(['ip' => '198.51.100.5', 'user_agent' => 'curl/8.4', 'evenement' => ActivityLog::LOGOUT, 'created_at' => '2026-03-17 10:00:00']);

        $this->assertSame([$a->id], $this->ids("user_id={$client->id}"));
        $this->assertSame([$b->id], $this->ids('email=Cible@Example.com'));
        $this->assertSame([$b->id], $this->ids('evenement=LOGIN_FAILED'));
        $this->assertSame([$c->id], $this->ids('ip=198.51.100.3'));
        $this->assertEqualsCanonicalizing([$a->id, $c->id], $this->ids('pays=fr'));
        $this->assertSame([$c->id], $this->ids('gravite=ALERT'));
        $this->assertSame([$a->id], $this->ids('plateforme=web&date_fin=2026-03-11'));
        $this->assertSame([$b->id], $this->ids('plateforme=android'));
        $this->assertSame([$c->id], $this->ids('plateforme=ios'));
        $this->assertEqualsCanonicalizing([$d->id, $e->id], $this->ids('plateforme=autre&date_debut=2026-03-01&date_fin=2026-03-31'));
        // bornes de dates incluses (jusqu'à 23:59:59 du jour de fin)
        $this->assertEqualsCanonicalizing([$b->id, $c->id], $this->ids('date_debut=2026-03-12&date_fin=2026-03-14'));
        // filtres combinés
        $this->assertSame([], $this->ids('pays=FR&gravite=WARNING'));
    }

    public function test_device_name_prioritaire_sur_le_user_agent_pour_la_plateforme(): void
    {
        $this->superAdmin();
        $mobile = $this->ligne(['email_saisi' => 'dev@y.fr', 'device_name' => 'Pixel-Android', 'user_agent' => 'Mozilla/5.0 (Linux; Android 14)']);   // UA navigateur, appareil Android
        $iphone = $this->ligne(['email_saisi' => 'dev@y.fr', 'device_name' => 'iphone-awa', 'user_agent' => 'okhttp/4.12.0']);                       // UA contradictoire
        $web = $this->ligne(['email_saisi' => 'dev@y.fr', 'device_name' => 'web-chrome', 'user_agent' => null]);
        $inconnu = $this->ligne(['email_saisi' => 'dev@y.fr', 'device_name' => 'mon-telephone', 'user_agent' => 'okhttp/4.12.0']);                  // device_name non reconnu : le UA décide

        $this->assertSame([$mobile->id, $inconnu->id], collect($this->ids('email=dev@y.fr&plateforme=android&ordre=asc&tri=created_at'))->sort()->values()->all());
        $this->assertSame([$iphone->id], $this->ids('email=dev@y.fr&plateforme=ios'));
        $this->assertSame([$web->id], $this->ids('email=dev@y.fr&plateforme=web'));
        $this->assertSame([], $this->ids('email=dev@y.fr&plateforme=autre'));

        $plateformes = collect($this->getJson('/api/v1/admin/activity-logs?email=dev@y.fr&tri=created_at&ordre=asc')->json('data.items'))->pluck('plateforme', 'id');
        $this->assertSame('android', $plateformes[$mobile->id]);
        $this->assertSame('ios', $plateformes[$iphone->id]);
        $this->assertSame('web', $plateformes[$web->id]);
        $this->assertSame('android', $plateformes[$inconnu->id]);
    }

    public function test_filtres_invalides_refuses(): void
    {
        $this->superAdmin();

        foreach (['evenement=DROP', 'gravite=GRAVE', 'ip=pas-une-ip', 'pays=FRA', 'plateforme=tv', 'date_debut=10/03/2026',
            'date_debut=2026-03-10&date_fin=2026-03-01', 'tri=password', 'ordre=up', 'user_id=abc'] as $requete) {
            $this->getJson('/api/v1/admin/activity-logs?'.$requete)->assertStatus(422);
        }
    }

    public function test_tri_sur_liste_blanche(): void
    {
        $this->superAdmin();
        $a = $this->ligne(['email_saisi' => 'tri@y.fr', 'ip' => '10.0.0.9']);
        $b = $this->ligne(['email_saisi' => 'tri@y.fr', 'ip' => '10.0.0.1']);

        $this->assertSame([$b->id, $a->id], $this->ids('email=tri@y.fr&tri=ip&ordre=asc'));
        $this->assertSame([$a->id, $b->id], $this->ids('email=tri@y.fr&tri=ip&ordre=desc'));
    }

    public function test_attribution_et_ville_approximative_quand_geo_renvoyee(): void
    {
        $this->superAdmin();
        $this->ligne(['email_saisi' => 'geo@y.fr', 'pays' => 'FR', 'ville' => 'Paris', 'geo_statut' => 'OK']);

        $r = $this->getJson('/api/v1/admin/activity-logs?email=geo@y.fr')->assertOk();
        $this->assertSame('IP Geolocation by DB-IP', $r->json('data.attribution.texte'));
        $this->assertSame('https://db-ip.com', $r->json('data.attribution.url'));
        $this->assertStringContainsString('approximative', $r->json('data.attribution.note'));
        $this->assertTrue($r->json('data.items.0.ville_approximative'));
        $this->assertSame('Paris', $r->json('data.items.0.ville'));
    }

    public function test_pas_d_attribution_sans_pays_ni_ville(): void
    {
        $this->superAdmin();
        $this->ligne(['email_saisi' => 'nogeo@y.fr', 'geo_statut' => 'PRIVE']);

        $r = $this->getJson('/api/v1/admin/activity-logs?email=nogeo@y.fr')->assertOk();
        $this->assertNull($r->json('data.attribution'));
    }

    public function test_champs_exposes_sans_secret(): void
    {
        $this->superAdmin();
        $user = User::factory()->create();
        $this->ligne(['user_id' => $user->id, 'email_saisi' => 'champs@y.fr', 'meta' => ['cible_id' => 3]]);

        $item = $this->getJson('/api/v1/admin/activity-logs?email=champs@y.fr')->assertOk()->json('data.items.0');
        $this->assertSame($user->email, $item['utilisateur']['email']);
        $this->assertSame('web', $item['plateforme']);
        $this->assertSame(1, $item['occurrences']);
        $this->assertArrayNotHasKey('password', $item['utilisateur']);
        $this->assertStringNotContainsString('password', json_encode($item));
    }

    public function test_la_consultation_est_journalisee_comme_lecture_sensible(): void
    {
        $super = $this->superAdmin();
        $this->getJson('/api/v1/admin/activity-logs')->assertOk();

        $this->assertSame(1, ActivityLog::where('evenement', ActivityLog::SENSITIVE_READ)->where('user_id', $super->id)->where('chemin', '/api/v1/admin/activity-logs')->count());
    }
}
