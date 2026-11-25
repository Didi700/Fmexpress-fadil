<?php

namespace App\Http\Middleware;

use App\Support\ApiResponse;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class EnsureRole
{
    public function handle(Request $request, Closure $next, string $roles): Response
    {
        $user = $request->user();
        $autorises = explode('|', $roles);

        if (! $user || ! in_array($user->role, $autorises, true)) {
            return ApiResponse::error('Accès refusé.', 403);
        }

        return $next($request);
    }
}
