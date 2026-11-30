<?php

namespace Tests\Feature\Geo;

use App\Contracts\GeoLocator;
use App\Contracts\VerificateurMmdb;
use App\Services\GeoIpInstallateur;
use App\Support\GeoResultat;
use Illuminate\Http\Client\Factory;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use RuntimeException;
use Tests\TestCase;

class InstallationGeoIpTest extends TestCase
{
    private string $dossier;

    protected function setUp(): void
    {
        parent::setUp();

        $this->dossier = sys_get_temp_dir().'/geoip-test-'.uniqid();
        mkdir($this->dossier, 0700, true);

        config([
            'fmexpress.activite.geoip.chemin' => $this->dossier.'/dbip-city-lite.mmdb',
            'fmexpress.activite.geoip.taille_min_octets' => 100,
            'fmexpress.activite.geoip.taille_max_octets' => 10 * 1024 * 1024,
        ]);
        $this->app->bind(VerificateurMmdb::class, FauxVerificateur::class);
        $this->travelTo('2026-11-27 12:00:00');
    }

    protected function tearDown(): void
    {
        foreach (glob($this->dossier.'/{,.}*', GLOB_BRACE) ?: [] as $f) {
            is_file($f) && unlink($f);
        }
        @rmdir($this->dossier);

        parent::tearDown();
    }

    private function base(): string
    {
        return $this->dossier.'/dbip-city-lite.mmdb';
    }

    private function contenu(string $marque = 'FAKEMMDB', int $taille = 500): string
    {
        return $marque.str_repeat('x', $taille);
    }

    private function aucunTemporaireRestant(): void
    {
        $this->assertSame([], glob(storage_path('app/geoip-tmp-*')) ?: [], 'Dossier temporaire non nettoyé');
        $this->assertSame([], glob($this->dossier.'/.installation-*') ?: [], 'Fichier intermédiaire non nettoyé');
    }

    // ---------- Téléchargement ----------

    public function test_url_officielle(): void
    {
        $this->assertSame(
            'https://download.db-ip.com/free/dbip-city-lite-2026-11.mmdb.gz',
            app(GeoIpInstallateur::class)->urlPourMois('2026-11')
        );

        foreach (['2026-13', '2026-1', '../etc', 'abc', ''] as $mauvais) {
            try {
                app(GeoIpInstallateur::class)->urlPourMois($mauvais);
                $this->fail("Mois accepté à tort : {$mauvais}");
            } catch (RuntimeException) {
                $this->addToAssertionCount(1);
            }
        }
    }

    public function test_telechargement_verification_et_installation(): void
    {
        Http::fake(['download.db-ip.com/*' => Http::response(gzencode($this->contenu()))]);

        $this->artisan('geoip:update', ['--accept-license' => true])
            ->expectsOutputToContain('CC BY 4.0')
            ->expectsOutputToContain('IP Geolocation by DB-IP')
            ->expectsOutputToContain('Base installée et vérifiée')
            ->assertSuccessful();

        $this->assertSame($this->contenu(), file_get_contents($this->base()));
        $this->assertSame(0640, fileperms($this->base()) & 0777);
        Http::assertSent(fn (Request $r) => $r->url() === 'https://download.db-ip.com/free/dbip-city-lite-2026-11.mmdb.gz');
        Http::assertSentCount(1);
        $this->aucunTemporaireRestant();
    }

    public function test_repli_sur_le_mois_precedent(): void
    {
        Http::fake([
            'download.db-ip.com/free/dbip-city-lite-2026-11.mmdb.gz' => Http::response('', 404),
            'download.db-ip.com/free/dbip-city-lite-2026-10.mmdb.gz' => Http::response(gzencode($this->contenu())),
        ]);

        $this->artisan('geoip:update', ['--accept-license' => true])->assertSuccessful();

        $this->assertFileExists($this->base());
        Http::assertSentCount(2);
        $this->aucunTemporaireRestant();
    }

    public function test_aucun_fichier_trouve(): void
    {
        Http::fake(['*' => Http::response('', 404)]);

        $this->artisan('geoip:update', ['--accept-license' => true])
            ->expectsOutputToContain('Aucun fichier trouvé')
            ->assertFailed();

        $this->assertFileDoesNotExist($this->base());
        $this->aucunTemporaireRestant();
    }

    public function test_mois_precis_et_mois_invalide(): void
    {
        Http::fake(['*' => Http::response(gzencode($this->contenu()))]);

        $this->artisan('geoip:update', ['--accept-license' => true, '--month' => '2026-09'])->assertSuccessful();
        Http::assertSent(fn (Request $r) => str_contains($r->url(), 'dbip-city-lite-2026-09.mmdb.gz'));
        Http::assertSentCount(1);

        $this->artisan('geoip:update', ['--accept-license' => true, '--month' => '2026-13'])
            ->expectsOutputToContain('Mois invalide')->assertFailed();
    }

    public function test_erreur_serveur_et_redirection_refusees(): void
    {
        Http::fake(['*' => Http::response('boum', 500)]);
        $this->artisan('geoip:update', ['--accept-license' => true])->expectsOutputToContain('HTTP 500')->assertFailed();

        Http::swap(new Factory);   // repart de fakes propres : sinon le fake 500 (premier défini) l'emporte
        Http::fake(['*' => Http::response('', 302, ['Location' => 'http://pirate.example/base.gz'])]);
        $this->artisan('geoip:update', ['--accept-license' => true])->expectsOutputToContain('HTTP 302')->assertFailed();

        Http::assertNotSent(fn (Request $r) => str_contains($r->url(), 'pirate.example'));
        $this->assertFileDoesNotExist($this->base());
        $this->aucunTemporaireRestant();
    }

    // ---------- Licence ----------

    public function test_sans_acceptation_non_interactif_rien_n_est_telecharge(): void
    {
        Http::fake();

        $this->artisan('geoip:update', ['--no-interaction' => true])
            ->expectsOutputToContain('--accept-license')
            ->assertFailed();

        Http::assertNothingSent();
    }

    public function test_confirmation_interactive_refusee_puis_acceptee(): void
    {
        Http::fake(['*' => Http::response(gzencode($this->contenu()))]);
        $question = 'Acceptez-vous la licence CC BY 4.0 et l\'obligation d\'attribution à DB-IP.com ?';

        $this->artisan('geoip:update')->expectsConfirmation($question, 'no')->assertFailed();
        Http::assertNothingSent();

        $this->artisan('geoip:update')->expectsConfirmation($question, 'yes')->assertSuccessful();
        $this->assertFileExists($this->base());
    }

    // ---------- Vérification et remplacement ----------

    public function test_fichier_invalide_ne_remplace_pas_l_ancienne_base(): void
    {
        file_put_contents($this->base(), 'ANCIENNE-BASE');
        Http::fake(['*' => Http::response(gzencode($this->contenu('CORROMPU')))]);

        $this->artisan('geoip:update', ['--accept-license' => true])
            ->expectsOutputToContain('Échec')
            ->expectsOutputToContain('n\'a pas été modifiée')
            ->assertFailed();

        $this->assertSame('ANCIENNE-BASE', file_get_contents($this->base()));
        $this->assertFileDoesNotExist($this->base().'.precedent');
        $this->aucunTemporaireRestant();
    }

    public function test_fichier_trop_petit_refuse(): void
    {
        file_put_contents($this->base(), 'ANCIENNE-BASE');
        Http::fake(['*' => Http::response(gzencode('FAKEMMDB'))]);   // 8 octets < minimum

        $this->artisan('geoip:update', ['--accept-license' => true])->expectsOutputToContain('trop petit')->assertFailed();

        $this->assertSame('ANCIENNE-BASE', file_get_contents($this->base()));
    }

    public function test_ancienne_base_conservee_en_precedent(): void
    {
        file_put_contents($this->base(), 'ANCIENNE-BASE');
        Http::fake(['*' => Http::response(gzencode($this->contenu()))]);

        $this->artisan('geoip:update', ['--accept-license' => true])->assertSuccessful();

        $this->assertSame($this->contenu(), file_get_contents($this->base()));
        $this->assertSame('ANCIENNE-BASE', file_get_contents($this->base().'.precedent'));
    }

    public function test_archive_corrompue_ou_bombe_de_decompression(): void
    {
        file_put_contents($this->base(), 'ANCIENNE-BASE');

        Http::fake(['*' => Http::response('ceci n\'est pas du gzip')]);
        $this->artisan('geoip:update', ['--accept-license' => true])->assertFailed();

        config(['fmexpress.activite.geoip.taille_max_octets' => 1000]);
        Http::swap(new Factory);   // repart de fakes propres : sinon le fake « pas du gzip » l'emporte
        Http::fake(['*' => Http::response(gzencode(str_repeat('A', 50000)))]);
        $this->artisan('geoip:update', ['--accept-license' => true])->expectsOutputToContain('trop volumineux')->assertFailed();

        $this->assertSame('ANCIENNE-BASE', file_get_contents($this->base()));
        $this->aucunTemporaireRestant();
    }

    // ---------- Installation depuis un fichier téléchargé à la main ----------

    public function test_depuis_un_fichier_mmdb_et_un_fichier_gz(): void
    {
        $brut = $this->dossier.'/manuel.mmdb';
        $gz = $this->dossier.'/manuel.mmdb.gz';
        file_put_contents($brut, $this->contenu('FAKEMMDB', 300));
        file_put_contents($gz, gzencode($this->contenu('FAKEMMDB', 700)));
        Http::fake();

        $this->artisan('geoip:update', ['--from-file' => $brut])->assertSuccessful();
        $this->assertSame($this->contenu('FAKEMMDB', 300), file_get_contents($this->base()));

        $this->artisan('geoip:update', ['--from-file' => $gz])->assertSuccessful();
        $this->assertSame($this->contenu('FAKEMMDB', 700), file_get_contents($this->base()));

        Http::assertNothingSent();
        $this->aucunTemporaireRestant();
    }

    public function test_depuis_un_fichier_introuvable_ou_invalide(): void
    {
        file_put_contents($this->base(), 'ANCIENNE-BASE');
        file_put_contents($this->dossier.'/mauvais.mmdb', $this->contenu('PAS-UNE-BASE'));

        $this->artisan('geoip:update', ['--from-file' => $this->dossier.'/absent.mmdb'])->expectsOutputToContain('introuvable')->assertFailed();
        $this->artisan('geoip:update', ['--from-file' => $this->dossier.'/mauvais.mmdb'])->assertFailed();

        $this->assertSame('ANCIENNE-BASE', file_get_contents($this->base()));
    }

    // ---------- geoip:lookup ----------

    public function test_commande_lookup(): void
    {
        $this->app->instance(GeoLocator::class, new FauxLocator(['41.74.0.10' => new GeoResultat('OK', 'BJ', 'Cotonou')]));

        $this->artisan('geoip:lookup', ['ip' => '41.74.0.10'])->expectsOutputToContain('Cotonou')->expectsOutputToContain('DB-IP')->assertSuccessful();
        $this->artisan('geoip:lookup', ['ip' => '192.168.1.1'])->expectsOutputToContain('jamais géolocalisée')->assertSuccessful();
        $this->artisan('geoip:lookup', ['ip' => 'pas-une-ip'])->expectsOutputToContain('invalide')->assertFailed();

        $this->app->instance(GeoLocator::class, new FauxLocator(['8.8.8.8' => new GeoResultat('INDISPONIBLE')], disponible: false));
        $this->artisan('geoip:lookup', ['ip' => '8.8.8.8'])->expectsOutputToContain('geoip:update')->assertFailed();
    }
}
