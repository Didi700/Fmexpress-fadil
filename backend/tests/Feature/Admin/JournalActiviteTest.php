<?php

namespace Tests\Feature\Admin;

use App\Models\ActivityLog;
use App\Models\Envoi;
use App\Models\User;
use App\Services\ActivityLogger;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Route;
use Illuminate\Support\Facades\Schema;
use Laravel\Sanctum\Sanctum;
use Tests\TestCase;

class JournalActiviteTest extends TestCase
{
    use RefreshDatabase;

    private function dernier(string $evenement): ?ActivityLog
    {
        return ActivityLog::where('evenement', $evenement)->latest('id')->first();
    }

    private function inscription(array $surcharge = []): array
    {
        return array_merge([
            'prenom' => 'Awa', 'nom' => 'Dossou', 'email' => 'awa@example.com',
            'password' => 'MotDePasseTresSecret#42', 'password_confirmation' => 'MotDePasseTresSecret#42',
            'device_name' => 'iphone-awa',
        ], $surcharge);
    }

    // ---------- Événements métier ----------

    public function test_inscription_est_journalisee(): void
    {
        $this->postJson('/api/v1/auth/register', $this->inscription())->assertCreated();

        $log = $this->dernier(ActivityLog::REGISTER);
        $this->assertNotNull($log);
        $this->assertSame(User::firstWhere('email', 'awa@example.com')->id, $log->user_id);
        $this->assertSame('INFO', $log->gravite);
        $this->assertSame('iphone-awa', $log->device_name);
        $this->assertSame('/api/v1/auth/register', $log->chemin);
        $this->assertSame('POST', $log->methode);
        $this->assertSame('127.0.0.1', $log->ip);
    }

    public function test_connexion_reussie_et_echouee(): void
    {
        $user = User::factory()->create(['email' => 'a@b.fr', 'password' => 'password123']);

        $this->postJson('/api/v1/auth/login', ['email' => 'a@b.fr', 'password' => 'password123', 'device_name' => 'android'])->assertOk();
        $ok = $this->dernier(ActivityLog::LOGIN_SUCCESS);
        $this->assertSame($user->id, $ok->user_id);
        $this->assertSame('android', $ok->device_name);

        $this->postJson('/api/v1/auth/login', ['email' => 'a@b.fr', 'password' => 'mauvais'])->assertStatus(401);
        $ko = $this->dernier(ActivityLog::LOGIN_FAILED);
        $this->assertSame('WARNING', $ko->gravite);
        $this->assertSame(401, $ko->statut_http);
        $this->assertSame($user->id, $ko->user_id);
        $this->assertSame('a@b.fr', $ko->email_saisi);

        $this->postJson('/api/v1/auth/login', ['email' => 'inconnu@b.fr', 'password' => 'x'])->assertStatus(401);
        $inconnu = $this->dernier(ActivityLog::LOGIN_FAILED);
        $this->assertNull($inconnu->user_id);
        $this->assertSame('inconnu@b.fr', $inconnu->email_saisi);
        $this->assertSame(2, ActivityLog::where('evenement', ActivityLog::LOGIN_FAILED)->count());
    }

    public function test_deconnexion_et_changement_de_mot_de_passe(): void
    {
        $user = User::factory()->create(['email' => 'a@b.fr', 'password' => 'password123']);
        $token = $this->postJson('/api/v1/auth/login', ['email' => 'a@b.fr', 'password' => 'password123', 'device_name' => 'mobile'])->json('data.token');

        $this->withToken($token)->putJson('/api/v1/profil/password', [
            'current_password' => 'password123', 'password' => 'nouveaumdp1', 'password_confirmation' => 'nouveaumdp1',
        ])->assertOk();
        $this->assertSame($user->id, $this->dernier(ActivityLog::PASSWORD_CHANGED)->user_id);

        $this->withToken($token)->postJson('/api/v1/auth/logout')->assertOk();
        $logout = $this->dernier(ActivityLog::LOGOUT);
        $this->assertSame($user->id, $logout->user_id);
        $this->assertSame('mobile', $logout->device_name);
    }

    public function test_creation_et_suppression_d_admin_sont_des_alertes(): void
    {
        $super = User::factory()->superAdmin()->create();
        Sanctum::actingAs($super);

        $id = $this->postJson('/api/v1/admin/admins', [
            'prenom' => 'Nou', 'nom' => 'Veau', 'email' => 'nouveau@fmexpress.test',
            'password' => 'unmotdepasse1', 'password_confirmation' => 'unmotdepasse1', 'role' => 'ADMIN',
        ])->assertCreated()->json('data.id');

        $cree = $this->dernier(ActivityLog::ADMIN_CREATED);
        $this->assertSame($super->id, $cree->user_id);
        $this->assertSame('ALERT', $cree->gravite);
        $this->assertSame(['cible_id' => $id, 'cible_role' => 'ADMIN', 'source' => null], $cree->meta);

        $this->deleteJson("/api/v1/admin/admins/{$id}")->assertOk();
        $supprime = $this->dernier(ActivityLog::ADMIN_DELETED);
        $this->assertSame($super->id, $supprime->user_id);
        $this->assertSame('ALERT', $supprime->gravite);
        $this->assertSame($id, $supprime->meta['cible_id']);
    }

    public function test_un_refus_metier_de_suppression_n_est_pas_journalise_comme_suppression(): void
    {
        $super = User::factory()->superAdmin()->create();
        Sanctum::actingAs($super);

        $this->deleteJson("/api/v1/admin/admins/{$super->id}")->assertStatus(422);

        $this->assertNull($this->dernier(ActivityLog::ADMIN_DELETED));
    }

    public function test_admin_create_en_ligne_de_commande_est_journalise(): void
    {
        $this->artisan('admin:create')
            ->expectsQuestion('Prénom', 'Awa')->expectsQuestion('Nom', 'Dossou')->expectsQuestion('Adresse e-mail', 'cli@fmexpress.test')
            ->expectsChoice('Rôle', 'SUPER_ADMIN', ['ADMIN', 'SUPER_ADMIN'])
            ->expectsQuestion('Mot de passe (8 caractères minimum)', 'unmotdepasse1')
            ->expectsQuestion('Confirmez le mot de passe', 'unmotdepasse1')
            ->assertSuccessful();

        $log = $this->dernier(ActivityLog::ADMIN_CREATED);
        $this->assertNull($log->user_id);
        $this->assertSame('cli', $log->meta['source']);
        $this->assertSame('SUPER_ADMIN', $log->meta['cible_role']);
    }

    public function test_changements_de_statut_et_de_paiement_sont_journalises(): void
    {
        $admin = User::factory()->admin()->create();
        $envoi = Envoi::factory()->create();
        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => 'CONFIRMEE'])->assertOk();
        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/paiement", ['statut_paiement' => 'PAYE'])->assertOk();

        $statut = $this->dernier(ActivityLog::ENVOI_STATUT);
        $this->assertSame($admin->id, $statut->user_id);
        $this->assertSame(['envoi_id' => $envoi->id, 'ancienne_valeur' => 'EN_ATTENTE_CONFIRMATION', 'nouvelle_valeur' => 'CONFIRMEE'], $statut->meta);
        $this->assertSame('PAYE', $this->dernier(ActivityLog::ENVOI_PAIEMENT)->meta['nouvelle_valeur']);

        // valeur inchangée : ni envoi_logs ni activity_logs
        $avant = ActivityLog::count();
        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => 'CONFIRMEE'])->assertOk();
        $this->assertSame($avant, ActivityLog::where('evenement', '!=', ActivityLog::ADMIN_ACTION)->count());
        $this->assertSame(1, ActivityLog::where('evenement', ActivityLog::ENVOI_STATUT)->count());
    }

    // ---------- Middleware ----------

    public function test_refus_403_et_401_sont_journalises_et_dedoublonnes(): void
    {
        $client = User::factory()->create();
        Sanctum::actingAs($client);

        $this->getJson('/api/v1/admin/dashboard')->assertStatus(403);
        $this->getJson('/api/v1/admin/dashboard')->assertStatus(403);       // doublon dans la minute
        $this->getJson('/api/v1/admin/envois')->assertStatus(403);           // autre chemin

        $this->assertSame(2, ActivityLog::where('evenement', ActivityLog::ACCESS_DENIED)->count());
        $log = $this->dernier(ActivityLog::ACCESS_DENIED);
        $this->assertSame($client->id, $log->user_id);
        $this->assertSame(403, $log->statut_http);
        $this->assertSame('/api/v1/admin/envois', $log->chemin);

        $this->app['auth']->forgetGuards();
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->getJson('/api/v1/auth/me')->assertStatus(401);
        $this->assertSame(1, ActivityLog::where('evenement', ActivityLog::UNAUTHENTICATED)->count());
        $this->assertNull($this->dernier(ActivityLog::UNAUTHENTICATED)->user_id);
    }

    public function test_actions_admin_sans_evenement_metier_et_lectures_sensibles(): void
    {
        Route::middleware('api')->prefix('api/v1/admin')->group(function () {
            Route::patch('/_action', fn () => response()->json(['ok' => true]))->middleware(['auth:sanctum', 'role:ADMIN|SUPER_ADMIN']);
        });

        $super = User::factory()->superAdmin()->create();
        Sanctum::actingAs($super);

        $this->patchJson('/api/v1/admin/_action')->assertOk();
        $this->assertSame($super->id, $this->dernier(ActivityLog::ADMIN_ACTION)->user_id);

        $this->getJson('/api/v1/admin/admins')->assertOk();
        $this->assertNotNull($this->dernier(ActivityLog::SENSITIVE_READ));

        // lectures ordinaires : rien
        $avant = ActivityLog::count();
        $this->getJson('/api/v1/admin/clients')->assertOk();
        $this->getJson('/api/v1/admin/dashboard')->assertOk();
        $this->getJson('/api/v1/meta/tarifs')->assertOk();
        $this->assertSame($avant, ActivityLog::count());
    }

    public function test_pas_de_doublon_entre_evenement_explicite_et_middleware(): void
    {
        $admin = User::factory()->admin()->create();
        $envoi = Envoi::factory()->create();
        Sanctum::actingAs($admin);

        $this->patchJson("/api/v1/admin/envois/{$envoi->id}/statut", ['statut' => 'CONFIRMEE'])->assertOk();

        $this->assertSame(1, ActivityLog::count());                         // ENVOI_STATUT seulement
        $this->assertNull($this->dernier(ActivityLog::ADMIN_ACTION));
    }

    // ---------- 429 et limiteur ----------

    public function test_429_de_connexion_journalise_et_reponse_uniforme(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'x@y.fr', 'password' => 'faux'])->assertStatus(401);
        }

        $r = $this->postJson('/api/v1/auth/login', ['email' => 'X@y.fr', 'password' => 'faux']);   // casse ignorée
        $r->assertStatus(429)->assertJsonPath('success', false)->assertJsonPath('data', null)->assertHeader('Retry-After');
        $this->assertStringContainsString('Réessayez dans', $r->json('message'));

        $log = $this->dernier(ActivityLog::LOGIN_THROTTLED);
        $this->assertNotNull($log);
        $this->assertSame(429, $log->statut_http);
        $this->assertSame('WARNING', $log->gravite);
        $this->assertSame('x@y.fr', $log->email_saisi);
        $this->assertSame(['limiteur' => 'email_ip_minute'], $log->meta);
        $this->assertSame(1, ActivityLog::where('evenement', ActivityLog::LOGIN_THROTTLED)->count());
        $this->assertSame(0, ActivityLog::where('evenement', ActivityLog::RATE_LIMITED)->count());   // pas de doublon
    }

    public function test_le_limiteur_est_par_email_et_par_ip(): void
    {
        for ($i = 0; $i < 5; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => 'a@y.fr', 'password' => 'faux'])->assertStatus(401);
        }
        $this->postJson('/api/v1/auth/login', ['email' => 'a@y.fr', 'password' => 'faux'])->assertStatus(429);

        // même IP, autre email : pas bloqué
        $this->postJson('/api/v1/auth/login', ['email' => 'b@y.fr', 'password' => 'faux'])->assertStatus(401);

        // même email, autre IP : pas bloqué
        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.9'])
            ->postJson('/api/v1/auth/login', ['email' => 'a@y.fr', 'password' => 'faux'])->assertStatus(401);
    }

    public function test_plafond_de_60_tentatives_par_heure_et_par_ip(): void
    {
        for ($i = 1; $i <= 60; $i++) {
            $this->postJson('/api/v1/auth/login', ['email' => "u{$i}@y.fr", 'password' => 'faux'])->assertStatus(401);
        }

        $this->postJson('/api/v1/auth/login', ['email' => 'u61@y.fr', 'password' => 'faux'])->assertStatus(429);
        $this->assertSame(['limiteur' => 'ip_heure'], $this->dernier(ActivityLog::LOGIN_THROTTLED)->meta);

        $this->withServerVariables(['REMOTE_ADDR' => '198.51.100.10'])
            ->postJson('/api/v1/auth/login', ['email' => 'u1@y.fr', 'password' => 'faux'])->assertStatus(401);
    }

    public function test_429_generique_est_journalise_une_fois_par_minute(): void
    {
        for ($i = 1; $i <= 5; $i++) {
            $this->postJson('/api/v1/auth/register', ['email' => "r{$i}@y.fr"])->assertStatus(422);
        }
        $this->postJson('/api/v1/auth/register', [])->assertStatus(429);
        $this->postJson('/api/v1/auth/register', [])->assertStatus(429);

        $this->assertSame(1, ActivityLog::where('evenement', ActivityLog::RATE_LIMITED)->count());
        $this->assertSame(429, $this->dernier(ActivityLog::RATE_LIMITED)->statut_http);
    }

    // ---------- Aucune donnée sensible ----------

    public function test_aucune_donnee_sensible_dans_la_base(): void
    {
        $secrets = [
            'MotDePasseTresSecret#42', 'FauxMotDePasse#99', 'NouveauSecret#77', 'Saisie-Mot-De-Passe-Dans-Email',
            'ABC123SECRETQUERY', 'CORPS-UNIQUE-XYZ-789', 'valeur-corps-statut',
        ];

        $this->postJson('/api/v1/auth/register', $this->inscription())->assertCreated();
        $this->postJson('/api/v1/auth/login', ['email' => 'awa@example.com', 'password' => 'FauxMotDePasse#99'])->assertStatus(401);
        // Une saisie qui n'est pas un e-mail est rejetée par la validation et n'atteint jamais le journal
        $this->postJson('/api/v1/auth/login', ['email' => 'Saisie-Mot-De-Passe-Dans-Email', 'password' => 'x'])->assertStatus(422);
        $token = $this->postJson('/api/v1/auth/login', ['email' => 'awa@example.com', 'password' => 'MotDePasseTresSecret#42'])->json('data.token');
        $secrets[] = $token;
        $secrets[] = explode('|', $token)[1];     // partie secrète du token

        // requête refusée avec query string et corps contenant des secrets
        $this->withToken($token)->patchJson('/api/v1/admin/envois/1/statut?access_token=ABC123SECRETQUERY', [
            'statut' => 'valeur-corps-statut', 'champ_libre' => 'CORPS-UNIQUE-XYZ-789',
        ])->assertStatus(403);

        $this->withToken($token)->putJson('/api/v1/profil/password', [
            'current_password' => 'MotDePasseTresSecret#42', 'password' => 'NouveauSecret#77', 'password_confirmation' => 'NouveauSecret#77',
        ])->assertOk();

        // admins : création (mot de passe dans le corps) et suppression
        $super = User::factory()->superAdmin()->create();
        $this->app['auth']->forgetGuards();
        Sanctum::actingAs($super);
        $id = $this->postJson('/api/v1/admin/admins?mot_de_passe=ABC123SECRETQUERY', [
            'prenom' => 'N', 'nom' => 'V', 'email' => 'nv@fmexpress.test', 'password' => 'MotDePasseTresSecret#42', 'password_confirmation' => 'MotDePasseTresSecret#42', 'role' => 'ADMIN',
        ])->assertCreated()->json('data.id');
        $this->deleteJson("/api/v1/admin/admins/{$id}")->assertOk();

        $this->assertGreaterThanOrEqual(7, ActivityLog::count());   // inscription, 2 connexions, refus 403, mot de passe, création et suppression d admin

        // Tout le contenu de la table, sérialisé de deux façons (modèle et SQL brut)
        $contenu = ActivityLog::all()->toJson().DB::table('activity_logs')->get()->toJson();

        foreach ($secrets as $secret) {
            $this->assertStringNotContainsString($secret, $contenu, "Fuite dans activity_logs : {$secret}");
        }
        // Mots-clés sensibles dans les colonnes de texte libre (le chemin d'URL « /profil/password »
        // et le nom d'événement PASSWORD_CHANGED sont des noms de route/événement, pas des données)
        $texteLibre = ActivityLog::all()->map(fn ($l) => $l->only(['email_saisi', 'user_agent', 'device_name', 'meta', 'ville']))->toJson();
        foreach (['password', 'Authorization', 'Bearer', 'access_token', 'mot_de_passe', 'champ_libre'] as $motCle) {
            $this->assertStringNotContainsStringIgnoringCase($motCle, $texteLibre, "Mot-clé sensible : {$motCle}");
        }

        // Même si le journal reçoit une saisie qui n'est pas un e-mail, elle n'est jamais conservée
        $log = app(ActivityLogger::class)->enregistrer(ActivityLog::LOGIN_FAILED, emailSaisi: 'Saisie-Mot-De-Passe-Dans-Email');
        $this->assertNull($log->email_saisi);
        $this->assertSame(0, ActivityLog::where('email_saisi', 'like', '%Saisie%')->count());
    }

    public function test_aucune_colonne_destinee_a_un_corps_ou_a_un_en_tete(): void
    {
        $colonnes = Schema::getColumnListing('activity_logs');

        foreach (['body', 'corps', 'payload', 'headers', 'authorization', 'token', 'password', 'query', 'request'] as $interdite) {
            $this->assertNotContains($interdite, $colonnes);
        }
    }

    public function test_meta_liste_blanche_stricte(): void
    {
        $logger = app(ActivityLogger::class);

        $meta = $logger->filtrerMeta([
            'envoi_id' => 5, 'cible_role' => 'ADMIN', 'limiteur' => 'x',
            'password' => 'secret', 'token' => 'abc', 'body' => ['a' => 1], 'authorization' => 'Bearer x',
            'ancienne_valeur' => ['tableau' => 'refusé'], 'nouvelle_valeur' => str_repeat('a', 300),
            'inconnue' => 'valeur',
        ]);

        $this->assertEquals(['envoi_id' => 5, 'cible_role' => 'ADMIN', 'limiteur' => 'x', 'nouvelle_valeur' => str_repeat('a', 100)], $meta);
        $this->assertSame(['envoi_id', 'nouvelle_valeur', 'cible_role', 'limiteur'], array_keys($meta));
        $this->assertSame(
            ['envoi_id', 'ancienne_valeur', 'nouvelle_valeur', 'cible_id', 'cible_role', 'role', 'limiteur', 'source'],
            ActivityLog::META_AUTORISEES
        );

        $log = $logger->enregistrer('TEST', meta: ['password' => 'secret', 'corps' => 'x']);
        $this->assertNull($log->fresh()->meta);   // rien d'autorisé : pas de JSON du tout
    }

    public function test_user_agent_tronque_et_chemin_sans_query_string(): void
    {
        $this->withHeader('User-Agent', str_repeat('U', 600))
            ->postJson('/api/v1/auth/login?secret=QUERYSECRET', ['email' => 'a@b.fr', 'password' => 'x'])->assertStatus(401);

        $log = $this->dernier(ActivityLog::LOGIN_FAILED);
        $this->assertSame(255, mb_strlen($log->user_agent));
        $this->assertSame('/api/v1/auth/login', $log->chemin);
    }

    public function test_une_panne_du_journal_ne_casse_pas_la_requete(): void
    {
        User::factory()->create(['email' => 'a@b.fr', 'password' => 'password123']);
        Schema::drop('activity_logs');

        $this->postJson('/api/v1/auth/login', ['email' => 'a@b.fr', 'password' => 'password123'])
            ->assertOk()->assertJsonStructure(['data' => ['token']]);
    }
}
