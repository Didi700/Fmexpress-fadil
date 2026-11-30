<?php

namespace Tests\Feature\Geo;

use App\Contracts\GeoLocator;
use App\Support\GeoResultat;

/** Faux localisateur : compte les appels et renvoie des réponses programmées. */
class FauxLocator implements GeoLocator
{
    public int $appels = 0;

    /** @param  array<string, GeoResultat|\Throwable>  $reponses */
    public function __construct(public array $reponses = [], public bool $disponible = true) {}

    public function disponible(): bool
    {
        return $this->disponible;
    }

    public function localiser(string $ip): GeoResultat
    {
        $this->appels++;
        $r = $this->reponses[$ip] ?? new GeoResultat(GeoResultat::INCONNU);

        if ($r instanceof \Throwable) {
            throw $r;
        }

        return $r;
    }
}
