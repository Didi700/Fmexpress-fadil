<?php

namespace App\Jobs;

use App\Models\ActivityLog;
use App\Services\GeoLocalisation;
use App\Support\GeoResultat;
use Illuminate\Foundation\Bus\Dispatchable;
use Throwable;

/**
 * Renseigne pays / ville / geo_statut d'une ligne du journal. Lancé avec dispatchAfterResponse() :
 * exécuté après l'envoi de la réponse HTTP, sans worker ni table jobs, et sans jamais en changer
 * le résultat (toute erreur est avalée et notée INDISPONIBLE).
 */
class GeolocaliserActivite
{
    use Dispatchable;

    public function __construct(public int $activityLogId) {}

    public function handle(GeoLocalisation $geo): void
    {
        try {
            $log = ActivityLog::find($this->activityLogId);   // peut avoir été purgé

            if (! $log || ! $log->ip || $log->geo_statut !== null) {
                return;
            }

            $resultat = $geo->resoudre($log->ip);

            $log->update(['pays' => $resultat->pays, 'ville' => $resultat->ville, 'geo_statut' => $resultat->statut]);
        } catch (Throwable $e) {
            report($e);

            try {
                ActivityLog::whereKey($this->activityLogId)->update(['geo_statut' => GeoResultat::INDISPONIBLE]);
            } catch (Throwable) {
                // rien de plus à faire : la requête HTTP est déjà partie
            }
        }
    }
}
