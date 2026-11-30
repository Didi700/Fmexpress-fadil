<?php

namespace App\Services;

use App\Contracts\GeoLocator;
use App\Support\GeoResultat;
use App\Support\IpPublique;
use Illuminate\Support\Facades\Cache;
use Throwable;

/**
 * Géolocalisation d'une IP avec cache (30 jours par défaut). Les IP privées/locales sont ignorées.
 * Les pannes (INDISPONIBLE) ne sont jamais mises en cache. La clé de cache est un hash : l'IP
 * n'apparaît pas en clair dans le cache.
 */
class GeoLocalisation
{
    public function __construct(private GeoLocator $locator) {}

    public function actif(): bool
    {
        return (bool) config('fmexpress.activite.geoip.actif', true);
    }

    public function disponible(): bool
    {
        return $this->locator->disponible();
    }

    /** Résultat connu sans appeler la base : IP privée, ou déjà en cache. */
    public function connuSansRecherche(string $ip): ?GeoResultat
    {
        if (! IpPublique::estPublique($ip)) {
            return new GeoResultat(GeoResultat::PRIVE);
        }

        try {
            $valeur = Cache::get($this->cle($ip));
        } catch (Throwable $e) {
            report($e);

            return null;
        }

        return is_array($valeur) ? GeoResultat::fromArray($valeur) : null;
    }

    public function resoudre(string $ip): GeoResultat
    {
        if ($connu = $this->connuSansRecherche($ip)) {
            return $connu;
        }

        $resultat = $this->locator->localiser($ip);

        $jours = match ($resultat->statut) {
            GeoResultat::OK => (int) config('fmexpress.activite.geoip.cache_jours', 30),
            GeoResultat::INCONNU => 7,
            default => 0,
        };

        if ($jours > 0) {
            try {
                Cache::put($this->cle($ip), $resultat->toArray(), now()->addDays($jours));
            } catch (Throwable $e) {
                report($e);
            }
        }

        return $resultat;
    }

    private function cle(string $ip): string
    {
        return 'geoip:'.sha1($ip);
    }
}
