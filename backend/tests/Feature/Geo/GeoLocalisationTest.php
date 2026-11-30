<?php

namespace Tests\Feature\Geo;

use App\Contracts\GeoLocator;
use App\Models\ActivityLog;
use App\Models\User;
use App\Services\DbIpGeoLocator;
use App\Services\GeoLocalisation;
use App\Support\GeoResultat;
use GeoIp2\Database\Reader;
use GeoIp2\Exception\AddressNotFoundException;
use GeoIp2\Model\City;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Cache;
use Mockery;
use RuntimeException;
use Tests\TestCase;

class GeoLocalisationTest extends TestCase
{
    use RefreshDatabase;

    private function installer(FauxLocator $faux): void
    {
        $this->app->instance(GeoLocator::class, $faux);
        $this->app->forgetInstance(GeoLocalisation::class);
        $this->app->forgetInstance(\App\Services\ActivityLogger::class);
        config(['fmexpress.activite.geoip.actif' => true]);
        Cache::flush();
    }

    private function echecConnexion(string $ip, string $email = 'x@y.fr'): void
    {
        $this->withServerVariables(['REMOTE_ADDR' => $ip])
            ->postJson('/api/v1/auth/login', ['email' => $email, 'password' => 'faux'])->assertStatus(401);
    }

    // ---------- DbIpGeoLocator (lecteur simulé) ----------

    private function localisateurAvecReader(?Reader $reader, bool $disponible = true): DbIpGeoLocator
    {
        return new class($reader, $disponible) extends DbIpGeoLocator {
            public function __construct(private ?Reader $faux, private bool $dispo)
            {
                parent::__construct('/chemin/inexistant.mmdb');
            }

            public function disponible(): bool
            {
                return $this->dispo;
            }

            protected function ouvrir(): ?Reader
            {
                return $this->dispo ? $this->faux : null;
            }
        };
    }

    public function test_dbip_renvoie_pays_et_ville(): void
    {
        $reader = Mockery::mock(Reader::class);
        $reader->shouldReceive('city')->with('41.74.0.10')->once()->andReturn(
            new City(['country' => ['iso_code' => 'BJ'], 'city' => ['names' => ['en' => 'Cotonou']]], ['en'])
        );

        $r = $this->localisateurAvecReader($reader)->localiser('41.74.0.10');

        $this->assertSame(['statut' => 'OK', 'pays' => 'BJ', 'ville' => 'Cotonou'], $r->toArray());
    }

    public function test_dbip_ville_absente_pays_seul(): void
    {
        $reader = Mockery::mock(Reader::class);
        $reader->shouldReceive('city')->andReturn(new City(['country' => ['iso_code' => 'FR']], ['en']));

        $r = $this->localisateurAvecReader($reader)->localiser('8.8.8.8');

        $this->assertSame(['statut' => 'OK', 'pays' => 'FR', 'ville' => null], $r->toArray());
    }

    public function test_dbip_ip_absente_de_la_base_donne_inconnu(): void
    {
        $reader = Mockery::mock(Reader::class);
        $reader->shouldReceive('city')->andThrow(new AddressNotFoundException('absente'));

        $this->assertSame('INCONNU', $this->localisateurAvecReader($reader)->localiser('8.8.8.8')->statut);
    }

    public function test_dbip_reponse_vide_donne_inconnu(): void
    {
        $reader = Mockery::mock(Reader::class);
        $reader->shouldReceive('city')->andReturn(new City([], ['en']));

        $this->assertSame('INCONNU', $this->localisateurAvecReader($reader)->localiser('8.8.8.8')->statut);
    }

    public function test_dbip_erreur_de_lecture_donne_indisponible_sans_exception(): void
    {
        $reader = Mockery::mock(Reader::class);
        $reader->shouldReceive('city')->andThrow(new RuntimeException('base corrompue'));

        $this->assertSame('INDISPONIBLE', $this->localisateurAvecReader($reader)->localiser('8.8.8.8')->statut);
    }

    public function test_dbip_base_absente_donne_indisponible(): void
    {
        $locator = $this->localisateurAvecReader(null, false);

        $this->assertFalse($locator->disponible());
        $this->assertSame('INDISPONIBLE', $locator->localiser('8.8.8.8')->statut);
    }

    public function test_dbip_ip_privee_jamais_recherchee(): void
    {
        $reader = Mockery::mock(Reader::class);
        $reader->shouldNotReceive('city');

        foreach (['127.0.0.1', '192.168.1.5', '10.0.0.1', '::1', '100.64.1.1'] as $ip) {
            $this->assertSame('PRIVE', $this->localisateurAvecReader($reader)->localiser($ip)->statut, $ip);
        }
    }

    public function test_dbip_vrai_fichier_absent(): void
    {
        $locator = new DbIpGeoLocator(sys_get_temp_dir().'/n-existe-pas-'.uniqid().'.mmdb');

        $this->assertFalse($locator->disponible());
        $this->assertSame('INDISPONIBLE', $locator->localiser('8.8.8.8')->statut);
    }

    // ---------- Cache ----------

    public function test_cache_evite_le_deuxieme_appel(): void
    {
        $faux = new FauxLocator(['8.8.8.8' => new GeoResultat('OK', 'US', 'Mountain View')]);
        $this->installer($faux);
        $service = app(GeoLocalisation::class);

        $this->assertSame('US', $service->resoudre('8.8.8.8')->pays);
        $this->assertSame('Mountain View', $service->resoudre('8.8.8.8')->ville);
        $this->assertSame(1, $faux->appels);
    }

    public function test_cache_30_jours_et_cle_sans_ip_en_clair(): void
    {
        $faux = new FauxLocator(['8.8.8.8' => new GeoResultat('OK', 'US', 'X')]);
        $this->installer($faux);

        app(GeoLocalisation::class)->resoudre('8.8.8.8');

        $this->assertTrue(Cache::has('geoip:'.sha1('8.8.8.8')));
        $this->assertFalse(Cache::has('geoip:8.8.8.8'));

        $this->travel(29)->days();
        $this->assertTrue(Cache::has('geoip:'.sha1('8.8.8.8')));
        $this->travel(2)->days();
        $this->assertFalse(Cache::has('geoip:'.sha1('8.8.8.8')));
    }

    public function test_les_pannes_ne_sont_pas_mises_en_cache(): void
    {
        $faux = new FauxLocator(['8.8.8.8' => new GeoResultat('INDISPONIBLE')]);
        $this->installer($faux);
        $service = app(GeoLocalisation::class);

        $service->resoudre('8.8.8.8');
        $service->resoudre('8.8.8.8');

        $this->assertSame(2, $faux->appels);
    }

    public function test_ip_privee_jamais_envoyee_au_localisateur(): void
    {
        $faux = new FauxLocator();
        $this->installer($faux);

        $this->assertSame('PRIVE', app(GeoLocalisation::class)->resoudre('192.168.0.9')->statut);
        $this->assertSame(0, $faux->appels);
    }

    // ---------- Intégration : journal + job après la réponse ----------

    public function test_le_journal_est_geolocalise_apres_la_reponse(): void
    {
        $faux = new FauxLocator(['8.8.8.8' => new GeoResultat('OK', 'BJ', 'Cotonou')]);
        $this->installer($faux);

        $this->echecConnexion('8.8.8.8');

        $log = ActivityLog::where('evenement', 'LOGIN_FAILED')->first();
        $this->assertSame('8.8.8.8', $log->ip);
        $this->assertSame('BJ', $log->pays);
        $this->assertSame('Cotonou', $log->ville);
        $this->assertSame('OK', $log->geo_statut);
        $this->assertSame(1, $faux->appels);
    }

    public function test_deuxieme_evenement_meme_ip_utilise_le_cache(): void
    {
        $faux = new FauxLocator(['8.8.8.8' => new GeoResultat('OK', 'BJ', 'Cotonou')]);
        $this->installer($faux);

        $this->echecConnexion('8.8.8.8', 'a@y.fr');
        $this->echecConnexion('8.8.8.8', 'b@y.fr');

        $this->assertSame(1, $faux->appels);
        $this->assertSame(2, ActivityLog::where('pays', 'BJ')->count());
    }

    public function test_ip_privee_marquee_prive_sans_recherche(): void
    {
        $faux = new FauxLocator();
        $this->installer($faux);

        $this->echecConnexion('192.168.1.50');
        $this->echecConnexion('127.0.0.1', 'autre@y.fr');

        $this->assertSame(0, $faux->appels);
        $this->assertSame(2, ActivityLog::where('geo_statut', 'PRIVE')->whereNull('pays')->count());
    }

    public function test_panne_du_localisateur_sans_consequence_sur_la_reponse(): void
    {
        $faux = new FauxLocator(['8.8.8.8' => new RuntimeException('boum')]);
        $this->installer($faux);
        User::factory()->create(['email' => 'a@b.fr', 'password' => 'password123']);

        $this->withServerVariables(['REMOTE_ADDR' => '8.8.8.8'])
            ->postJson('/api/v1/auth/login', ['email' => 'a@b.fr', 'password' => 'password123'])
            ->assertOk()->assertJsonStructure(['data' => ['token']]);

        $log = ActivityLog::where('evenement', 'LOGIN_SUCCESS')->first();
        $this->assertSame('INDISPONIBLE', $log->geo_statut);
        $this->assertNull($log->pays);
    }

    public function test_base_absente_marque_indisponible_sans_job(): void
    {
        $faux = new FauxLocator(disponible: false);
        $this->installer($faux);

        $this->echecConnexion('8.8.8.8');

        $this->assertSame(0, $faux->appels);
        $this->assertSame('INDISPONIBLE', ActivityLog::first()->geo_statut);
    }

    public function test_fonction_desactivee(): void
    {
        $faux = new FauxLocator(['8.8.8.8' => new GeoResultat('OK', 'BJ', 'Cotonou')]);
        $this->installer($faux);
        config(['fmexpress.activite.geoip.actif' => false]);

        $this->echecConnexion('8.8.8.8');

        $this->assertSame(0, $faux->appels);
        $this->assertNull(ActivityLog::first()->geo_statut);
    }

    public function test_ligne_purgee_avant_le_job_ne_provoque_aucune_erreur(): void
    {
        $this->installer(new FauxLocator(['8.8.8.8' => new GeoResultat('OK', 'BJ', 'X')]));

        (new \App\Jobs\GeolocaliserActivite(999999))->handle(app(GeoLocalisation::class));

        $this->assertSame(0, ActivityLog::count());
    }
}
