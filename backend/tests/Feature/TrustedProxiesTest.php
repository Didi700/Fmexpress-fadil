<?php

namespace Tests\Feature;

use Illuminate\Support\Facades\Route;
use Tests\TestCase;

class TrustedProxiesTest extends TestCase
{
    private ?string $proxies = null;

    public function createApplication()
    {
        if ($this->proxies !== null) {
            putenv('TRUSTED_PROXIES='.$this->proxies);
            $_ENV['TRUSTED_PROXIES'] = $_SERVER['TRUSTED_PROXIES'] = $this->proxies;
        }

        return parent::createApplication();
    }

    protected function tearDown(): void
    {
        putenv('TRUSTED_PROXIES');
        unset($_ENV['TRUSTED_PROXIES'], $_SERVER['TRUSTED_PROXIES']);
        parent::tearDown();
    }

    private function ipVue(): string
    {
        Route::get('api/_ip', fn () => response()->json(['ip' => request()->ip()]));

        return $this->withServerVariables(['REMOTE_ADDR' => '10.0.0.1'])
            ->getJson('/api/_ip', ['X-Forwarded-For' => '203.0.113.7'])->json('ip');
    }

    public function test_sans_proxy_de_confiance_l_en_tete_est_ignore(): void
    {
        $this->assertSame('10.0.0.1', $this->ipVue());
    }

    public function test_proxy_de_confiance_donne_l_ip_du_client(): void
    {
        $this->proxies = '10.0.0.1';
        $this->refreshApplication();

        $this->assertSame('203.0.113.7', $this->ipVue());
    }

    public function test_un_autre_proxy_n_est_pas_cru(): void
    {
        $this->proxies = '192.168.1.1';
        $this->refreshApplication();

        $this->assertSame('10.0.0.1', $this->ipVue());
    }
}
