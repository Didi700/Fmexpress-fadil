<?php

use App\Support\ApiResponse;
use Illuminate\Auth\AuthenticationException;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Database\Eloquent\ModelNotFoundException;
use Illuminate\Foundation\Application;
use Illuminate\Foundation\Configuration\Exceptions;
use Illuminate\Foundation\Configuration\Middleware;
use Illuminate\Http\Request;
use Illuminate\Http\Exceptions\ThrottleRequestsException;
use Illuminate\Validation\ValidationException;
use Symfony\Component\HttpKernel\Exception\AccessDeniedHttpException;
use Symfony\Component\HttpKernel\Exception\NotFoundHttpException;

return Application::configure(basePath: dirname(__DIR__))
    ->withRouting(
        web: __DIR__.'/../routes/web.php',
        api: __DIR__.'/../routes/api.php',
        commands: __DIR__.'/../routes/console.php',
        health: '/up',
    )
    ->withMiddleware(function (Middleware $middleware) {
        $middleware->alias([
            'role' => \App\Http\Middleware\EnsureRole::class,
        ]);
        // Derrière un proxy (Render, Docker, nginx), définir TRUSTED_PROXIES dans .env
        // (liste d'IP séparées par des virgules, ou * si l'app n'est joignable QUE via le proxy).
        // Sans cela, request()->ip() renverrait l'IP du proxy : limiteur et journal faussés.
        $proxies = env('TRUSTED_PROXIES');
        if ($proxies) {
            $middleware->trustProxies(at: $proxies === '*' ? '*' : array_map('trim', explode(',', $proxies)));
        }

        $middleware->api(append: [\App\Http\Middleware\RecordActivity::class]);
        $middleware->append(\App\Http\Middleware\LogActivity::class);
    })
    ->withExceptions(function (Exceptions $exceptions) {
        $exceptions->shouldRenderJsonWhen(fn (Request $request) => $request->is('api/*') || $request->expectsJson());

        $exceptions->render(fn (ValidationException $e, Request $r) => ApiResponse::error('Les données envoyées sont invalides.', 422, $e->errors()));
        $exceptions->render(fn (AuthenticationException $e, Request $r) => ApiResponse::error('Non authentifié.', 401));
        $exceptions->render(fn (AuthorizationException|AccessDeniedHttpException $e, Request $r) => ApiResponse::error('Accès refusé.', 403));
        $exceptions->render(fn (ModelNotFoundException|NotFoundHttpException $e, Request $r) => ApiResponse::error('Ressource introuvable.', 404));
        // Les en-têtes du limiteur (Retry-After, X-RateLimit-*) sont conservés : l'app mobile affiche un compte à rebours.
        $exceptions->render(fn (ThrottleRequestsException $e, Request $r) => ApiResponse::error('Trop de requêtes, réessayez dans un instant.', 429)->withHeaders($e->getHeaders()));
    })->create();
