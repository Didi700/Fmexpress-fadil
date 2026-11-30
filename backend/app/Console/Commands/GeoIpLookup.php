<?php

namespace App\Console\Commands;

use App\Contracts\GeoLocator;
use App\Support\IpPublique;
use Illuminate\Console\Command;

class GeoIpLookup extends Command
{
    protected $signature = 'geoip:lookup {ip : Adresse IP à géolocaliser}';

    protected $description = 'Teste la base DB-IP : géolocalise une IP (sans cache, sans base de données applicative)';

    public function handle(GeoLocator $locator): int
    {
        $ip = (string) $this->argument('ip');

        if (filter_var($ip, FILTER_VALIDATE_IP) === false) {
            $this->error('Adresse IP invalide.');

            return self::FAILURE;
        }

        $this->line('Base disponible : '.($locator->disponible() ? 'oui' : 'NON (lancez php artisan geoip:update)'));
        $this->line('IP publique : '.(IpPublique::estPublique($ip) ? 'oui' : 'non (jamais géolocalisée)'));

        $r = $locator->localiser($ip);

        $this->table(['Statut', 'Pays', 'Ville (approximative)'], [[$r->statut, $r->pays ?? '-', $r->ville ?? '-']]);
        $this->line('IP Geolocation by DB-IP — https://db-ip.com');

        return $r->statut === 'INDISPONIBLE' ? self::FAILURE : self::SUCCESS;
    }
}
