<?php

namespace App\Support;

/**
 * Une IP est « publique » si elle est routable sur Internet. Les IP privées, locales, réservées,
 * de documentation, CGNAT, multicast, etc. ne sont jamais envoyées à la géolocalisation.
 */
class IpPublique
{
    private const NON_PUBLIQUES = [
        // IPv4
        '0.0.0.0/8', '10.0.0.0/8', '100.64.0.0/10', '127.0.0.0/8', '169.254.0.0/16', '172.16.0.0/12',
        '192.0.0.0/24', '192.0.2.0/24', '192.168.0.0/16', '198.18.0.0/15', '198.51.100.0/24',
        '203.0.113.0/24', '224.0.0.0/4', '240.0.0.0/4',
        // IPv6
        '::/128', '::1/128', '100::/64', '2001:db8::/32', 'fc00::/7', 'fe80::/10', 'ff00::/8',
    ];

    public static function estPublique(?string $ip): bool
    {
        if ($ip === null || filter_var($ip, FILTER_VALIDATE_IP) === false) {
            return false;
        }

        $binaire = inet_pton($ip);

        // IPv4 encapsulée dans IPv6 (::ffff:a.b.c.d) : on teste l'IPv4 réelle
        if (strlen($binaire) === 16 && str_starts_with($binaire, str_repeat("\0", 10)."\xff\xff")) {
            return self::estPublique(inet_ntop(substr($binaire, 12)));
        }

        foreach (self::NON_PUBLIQUES as $reseau) {
            if (self::dansReseau($binaire, $reseau)) {
                return false;
            }
        }

        return true;
    }

    private static function dansReseau(string $binaire, string $cidr): bool
    {
        [$base, $bits] = explode('/', $cidr);
        $reseau = inet_pton($base);

        if (strlen($reseau) !== strlen($binaire)) {
            return false;   // IPv4 contre IPv6
        }

        $bits = (int) $bits;
        $octets = intdiv($bits, 8);

        if ($octets > 0 && substr($binaire, 0, $octets) !== substr($reseau, 0, $octets)) {
            return false;
        }

        $reste = $bits % 8;

        if ($reste === 0) {
            return true;
        }

        $masque = (0xFF << (8 - $reste)) & 0xFF;

        return (ord($binaire[$octets]) & $masque) === (ord($reseau[$octets]) & $masque);
    }
}
