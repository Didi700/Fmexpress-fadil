<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

/**
 * Journal technique des requêtes (storage/logs/laravel.log).
 * Ne consigne JAMAIS : corps de requête, en-têtes (donc pas de token),
 * query string, ni email. Uniquement méthode, chemin, statut, IP et id utilisateur.
 */
class LogActivity
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        $status = $response->getStatusCode();
        $message = sprintf(
            '[%s] /%s - Status: %d - IP: %s - User: %s',
            $request->method(),
            ltrim($request->path(), '/'),
            $status,
            $request->ip(),
            $request->user()?->id ?? 'visiteur',
        );

        if ($status >= 500) {
            Log::error($message);
        } elseif ($status >= 400) {
            Log::warning($message);
        } else {
            Log::info($message);
        }

        return $response;
    }
}
