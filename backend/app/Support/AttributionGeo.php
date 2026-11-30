<?php

namespace App\Support;

/** Texte d'attribution DB-IP (licence CC BY 4.0), renvoyé par l'API quand un pays ou une ville est montré. */
class AttributionGeo
{
    /** @return array{texte: string, url: string, note: string} */
    public static function donnees(): array
    {
        return [
            'texte' => (string) config('fmexpress.activite.geoip.attribution.texte'),
            'url' => (string) config('fmexpress.activite.geoip.attribution.url'),
            'note' => (string) config('fmexpress.activite.geoip.attribution.note'),
        ];
    }
}
