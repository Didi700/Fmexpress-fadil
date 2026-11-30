<?php

namespace App\Http\Middleware;

use App\Models\ActivityLog;
use App\Services\ActivityLogger;
use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Cache;
use Symfony\Component\HttpFoundation\Response;

/**
 * Journal d'activité de sécurité (table activity_logs) pour le groupe API.
 *  - 401 / 403 / 429 : événement générique, dédoublonné (1 par IP+type+chemin et par minute)
 *    pour qu'un flot de requêtes ne sature pas la base ;
 *  - /admin/* : écritures sans événement métier explicite (ADMIN_ACTION) et lectures sensibles ;
 *  - jamais de corps, d'en-tête, de token ni de query string.
 * Les événements métier (connexion, statut, admins…) sont écrits explicitement par les contrôleurs
 * et les services ; le middleware ne les double pas.
 */
class RecordActivity
{
    public function __construct(private ActivityLogger $journal) {}

    public function handle(Request $request, Closure $next): Response
    {
        return $next($request);
    }

    /**
     * Exécuté une fois la réponse FINALE construite : les 401 et 429 sont des exceptions rendues
     * par le gestionnaire d'erreurs, donc invisibles dans handle(). L'écriture a lieu après l'envoi
     * de la réponse (n'allonge pas le temps de réponse).
     */
    public function terminate(Request $request, Response $response): void
    {
        if (! $request->attributes->get('activity_logged')) {
            $this->enregistrerSiPertinent($request, $response->getStatusCode());
        }
    }

    private function enregistrerSiPertinent(Request $request, int $statut): void
    {
        $user = $request->user();

        [$evenement, $gravite] = match (true) {
            $statut === 401 => [ActivityLog::UNAUTHENTICATED, ActivityLog::WARNING],
            $statut === 403 => [ActivityLog::ACCESS_DENIED, ActivityLog::WARNING],
            $statut === 429 => [ActivityLog::RATE_LIMITED, ActivityLog::WARNING],
            $statut < 400 && $request->is('api/v1/admin/*') && ! $request->isMethodSafe() => [ActivityLog::ADMIN_ACTION, ActivityLog::INFO],
            $statut < 400 && $this->estLectureSensible($request) => [ActivityLog::SENSITIVE_READ, ActivityLog::INFO],
            default => [null, null],
        };

        if ($evenement === null) {
            return;
        }

        // Dédoublonnage des événements d'échec (anti-saturation du journal) : une seule ligne par minute,
        // mais les requêtes écartées sont COMPTÉES (colonne occurrences) pour que les alertes voient la rafale.
        $cle = null;

        if ($statut >= 400) {
            $cle = 'activity:'.$evenement.':'.sha1(($request->ip() ?? '').'|'.($user?->id ?? '').'|'.$request->method().'|'.$request->path());

            if (! Cache::add($cle, 1, 60)) {
                if ($ligneId = Cache::get($cle.':ligne')) {
                    try {
                        ActivityLog::whereKey($ligneId)->increment('occurrences');
                    } catch (\Throwable $e) {
                        report($e);   // une panne du journal ne doit jamais casser la requête
                    }
                }

                return;
            }
        }

        $log = $this->journal->enregistrer($evenement, $gravite, $user, statutHttp: $statut, request: $request);

        if ($cle !== null && $log !== null) {
            Cache::put($cle.':ligne', $log->id, 60);
        }
    }

    private function estLectureSensible(Request $request): bool
    {
        return $request->isMethodSafe()
            && $request->is(...config('fmexpress.activite.lectures_sensibles', []));
    }
}
