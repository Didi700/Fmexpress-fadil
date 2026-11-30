<?php

namespace Tests\Unit;

use App\Support\IpPublique;
use PHPUnit\Framework\Attributes\DataProvider;
use PHPUnit\Framework\TestCase;

class IpPubliqueTest extends TestCase
{
    /** @return array<string, array{string}> */
    public static function nonPubliques(): array
    {
        return [
            'loopback' => ['127.0.0.1'], 'loopback autre' => ['127.5.5.5'], '10/8' => ['10.1.2.3'],
            '172.16/12 bas' => ['172.16.0.1'], '172.16/12 haut' => ['172.31.255.254'], '192.168' => ['192.168.1.20'],
            'link-local' => ['169.254.10.10'], 'CGNAT (réseaux mobiles)' => ['100.64.0.1'], 'CGNAT haut' => ['100.127.255.255'],
            '0.0.0.0' => ['0.0.0.0'], 'multicast' => ['224.0.0.1'], 'réservée' => ['240.0.0.1'], 'broadcast' => ['255.255.255.255'],
            'doc TEST-NET-1' => ['192.0.2.5'], 'doc TEST-NET-2' => ['198.51.100.9'], 'doc TEST-NET-3' => ['203.0.113.7'],
            'benchmark' => ['198.18.0.1'],
            'IPv6 loopback' => ['::1'], 'IPv6 non spécifiée' => ['::'], 'IPv6 ULA' => ['fd12:3456::1'], 'IPv6 link-local' => ['fe80::1'],
            'IPv6 doc' => ['2001:db8::1'], 'IPv6 multicast' => ['ff02::1'],
            'IPv4-mappée privée' => ['::ffff:192.168.1.1'], 'IPv4-mappée loopback' => ['::ffff:127.0.0.1'],
            'invalide' => ['pas-une-ip'], 'vide' => [''], 'incomplète' => ['192.168.1'], 'hors plage' => ['256.1.1.1'],
        ];
    }

    #[DataProvider('nonPubliques')]
    public function test_ip_non_publique(string $ip): void
    {
        $this->assertFalse(IpPublique::estPublique($ip), $ip);
    }

    /** @return array<string, array{string}> */
    public static function publiques(): array
    {
        return [
            'google dns' => ['8.8.8.8'], 'cloudflare' => ['1.1.1.1'], 'avant 172.16' => ['172.15.255.255'],
            'après 172.31' => ['172.32.0.1'], 'avant CGNAT' => ['100.63.255.255'], 'après CGNAT' => ['100.128.0.1'],
            'béninoise' => ['41.74.0.10'], 'IPv6 cloudflare' => ['2606:4700:4700::1111'], 'IPv4-mappée publique' => ['::ffff:8.8.8.8'],
        ];
    }

    #[DataProvider('publiques')]
    public function test_ip_publique(string $ip): void
    {
        $this->assertTrue(IpPublique::estPublique($ip), $ip);
    }

    public function test_null(): void
    {
        $this->assertFalse(IpPublique::estPublique(null));
    }
}
