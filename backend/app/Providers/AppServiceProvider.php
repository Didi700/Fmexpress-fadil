<?php

namespace App\Providers;

use App\Contracts\GeoLocator;
use App\Contracts\VerificateurMmdb;
use App\Models\ActivityLog;
use App\Services\DbIpGeoLocator;
use App\Services\ReaderVerificateur;
use App\Services\ActivityLogger;
use App\Support\ApiResponse;
use Illuminate\Cache\RateLimiting\Limit;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\RateLimiter;
use Illuminate\Support\ServiceProvider;

class AppServiceProvider extends ServiceProvider
{
    /**
     * Register any application services.
     */
    public function register(): void
    {
        $this->app->singleton(GeoLocator::class, fn () => new DbIpGeoLocator());
        $this->app->bind(VerificateurMmdb::class, ReaderVerificateur::class);
    }

    /**
     * Bootstrap any application services.
     */
    public function boot(): void
    {
        $this->configurerLimiteurConnexion();
    }

    /**
     * Connexion : 5 tentatives par minute pour un même couple e-mail + IP, et un plafond de
     * 60 tentatives par heure et par IP (réseaux mobiles partagés : volontairement large).
     * Chaque blocage est journalisé (LOGIN_THROTTLED) et renvoyé au format JSON uniforme.
     */
    private function configurerLimiteurConnexion(): void
    {
        RateLimiter::for('login', function (Request $request) {
            $email = is_string($request->input('email')) ? mb_strtolower(trim($request->input('email'))) : '';
            $ip = (string) $request->ip();

            $reponse = fn (string $limiteur) => function (Request $req, array $headers) use ($limiteur) {
                app(ActivityLogger::class)->enregistrer(
                    ActivityLog::LOGIN_THROTTLED,
                    ActivityLog::WARNING,
                    emailSaisi: is_string($req->input('email')) ? $req->input('email') : null,
                    meta: ['limiteur' => $limiteur],
                    statutHttp: 429,
                    request: $req,
                );

                $attente = (int) ($headers['Retry-After'] ?? 60);

                return ApiResponse::error("Trop de tentatives de connexion. Réessayez dans {$attente} secondes.", 429)
                    ->withHeaders($headers);
            };

            return [
                Limit::perMinute(5)->by('login-email:'.$email.'|'.$ip)->response($reponse('email_ip_minute')),
                Limit::perHour(60)->by('login-ip:'.$ip)->response($reponse('ip_heure')),
            ];
        });
    }
}
