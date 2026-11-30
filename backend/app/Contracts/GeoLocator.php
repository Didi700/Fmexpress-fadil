<?php

namespace App\Contracts;

use App\Support\GeoResultat;

interface GeoLocator
{
    /** La base de géolocalisation est-elle installée et utilisable ? */
    public function disponible(): bool;

    /** Ne lève jamais d'exception : toute panne devient GeoResultat::INDISPONIBLE. */
    public function localiser(string $ip): GeoResultat;
}
