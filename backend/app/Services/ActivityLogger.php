<?php

namespace App\Services;

use App\Jobs\GeolocaliserActivite;
use App\Models\ActivityLog;
use App\Models\User;
use App\Support\GeoResultat;
use Illuminate\Http\Request;
use Throwable;

/**
 * Écrit dans activity_logs. Ne lève JAMAIS d'exception : une panne du journal ne doit pas casser
 * la requête. À appeler APRÈS le commit d'une transaction (sur PostgreSQL, une erreur SQL avalée
 * dans une transaction la laisserait « abortée »).
 */
class ActivityLogger
{
    public function __construct(private GeoLocalisation $geo) {}

    /**
     * @param  array<string, mixed>  $meta  filtré par la liste blanche ActivityLog::META_AUTORISEES
     */
    public function enregistrer(
        string $evenement,
        string $gravite = ActivityLog::INFO,
        ?User $user = null,
        ?string $emailSaisi = null,
        array $meta = [],
        ?int $statutHttp = null,
        ?string $deviceName = null,
        ?Request $request = null,
    ): ?ActivityLog {
        try {
            $request ??= request();
            $request->attributes->set('activity_logged', true);   // évite les doublons avec le middleware

            $meta = $this->filtrerMeta($meta);

            $ip = $request->ip();

            // Résultat connu sans appeler la base (IP privée, cache, base absente) ; sinon recherche différée.
            $geo = null;
            $differer = false;

            if ($ip !== null && $this->geo->actif()) {
                $geo = $this->geo->connuSansRecherche($ip)
                    ?? (! $this->geo->disponible() ? new GeoResultat(GeoResultat::INDISPONIBLE) : null);
                $differer = $geo === null;
            }

            $log = ActivityLog::create([
                'user_id' => $user?->id,
                'email_saisi' => $this->emailValide($emailSaisi),
                'evenement' => $evenement,
                'gravite' => $gravite,
                'ip' => $ip,
                'user_agent' => $this->tronquer($request->userAgent(), 255),
                'methode' => $request->method(),
                // path() : jamais de query string (elle pourrait contenir un secret)
                'chemin' => $this->tronquer('/'.ltrim($request->path(), '/'), 255),
                'statut_http' => $statutHttp,
                'device_name' => $this->tronquer($deviceName, 100),
                'meta' => $meta === [] ? null : $meta,
                'pays' => $geo?->pays,
                'ville' => $geo?->ville,
                'geo_statut' => $geo?->statut,
            ]);

            // IP publique sans résultat immédiat : géolocalisation après l'envoi de la réponse.
            if ($differer) {
                GeolocaliserActivite::dispatchAfterResponse($log->id);
            }

            return $log;
        } catch (Throwable $e) {
            report($e);

            return null;
        }
    }

    /**
     * @param  array<string, mixed>  $meta
     * @return array<string, scalar|null>
     */
    public function filtrerMeta(array $meta): array
    {
        $resultat = [];

        foreach (ActivityLog::META_AUTORISEES as $cle) {
            if (! array_key_exists($cle, $meta)) {
                continue;
            }

            $valeur = $meta[$cle];

            if (is_string($valeur)) {
                $valeur = $this->tronquer($valeur, 100);
            } elseif (! is_int($valeur) && ! is_float($valeur) && ! is_bool($valeur) && $valeur !== null) {
                continue;   // tableaux / objets : jamais conservés
            }

            $resultat[$cle] = $valeur;
        }

        return $resultat;
    }

    /** Une saisie qui n'est pas une adresse e-mail (ex. un mot de passe tapé au mauvais endroit) n'est jamais conservée. */
    private function emailValide(?string $saisie): ?string
    {
        $saisie = $saisie === null ? null : mb_strtolower(trim($saisie));

        return $saisie !== null && filter_var($saisie, FILTER_VALIDATE_EMAIL) ? $this->tronquer($saisie, 255) : null;
    }

    private function tronquer(?string $valeur, int $max): ?string
    {
        return $valeur === null ? null : mb_substr($valeur, 0, $max);
    }
}
