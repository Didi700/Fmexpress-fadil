<?php

namespace App\Services;

use App\Contracts\GeoLocator;
use App\Support\GeoResultat;
use App\Support\IpPublique;
use GeoIp2\Database\Reader;
use GeoIp2\Exception\AddressNotFoundException;
use Throwable;

/**
 * Géolocalisation hors ligne avec la base « DB-IP City Lite » (fichier .mmdb, format MaxMind DB).
 * Aucune IP ne quitte le serveur. Précision : pays fiable, ville approximative.
 * Licence DB-IP Lite : CC BY 4.0 → attribution « IP Geolocation by DB-IP » (https://db-ip.com).
 */
class DbIpGeoLocator implements GeoLocator
{
    private ?Reader $reader = null;

    public function __construct(private readonly ?string $chemin = null) {}

    public function chemin(): string
    {
        return $this->chemin ?? (string) config('fmexpress.activite.geoip.chemin');
    }

    public function disponible(): bool
    {
        return is_file($this->chemin()) && is_readable($this->chemin());
    }

    public function localiser(string $ip): GeoResultat
    {
        if (! IpPublique::estPublique($ip)) {
            return new GeoResultat(GeoResultat::PRIVE);
        }

        try {
            $reader = $this->ouvrir();

            if ($reader === null) {
                return new GeoResultat(GeoResultat::INDISPONIBLE);
            }

            $ville = $reader->city($ip);
        } catch (AddressNotFoundException) {
            return new GeoResultat(GeoResultat::INCONNU);
        } catch (Throwable $e) {
            report($e);

            return new GeoResultat(GeoResultat::INDISPONIBLE);
        }

        $pays = $ville->country->isoCode;
        $nomVille = $ville->city->name;

        if ($pays === null && $nomVille === null) {
            return new GeoResultat(GeoResultat::INCONNU);
        }

        return new GeoResultat(GeoResultat::OK, $pays, $nomVille === null ? null : mb_substr($nomVille, 0, 100));
    }

    /** Surchargeable (tests). */
    protected function ouvrir(): ?Reader
    {
        if ($this->reader === null && $this->disponible()) {
            $this->reader = new Reader($this->chemin());
        }

        return $this->reader;
    }
}
