<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;

class LogActivity
{
    public function handle(Request $request, Closure $next)
    {
        $response = $next($request);

        $status = $response->getStatusCode();
        $method = $request->method();
        $url    = $request->fullUrl();
        $ip     = $request->ip();
        $user   = $request->user() ? $request->user()->email : 'visiteur';

        if ($status >= 500) {
            Log::error("[$method] $url - Status: $status - IP: $ip - User: $user");
        } elseif ($status >= 400) {
            Log::warning("[$method] $url - Status: $status - IP: $ip - User: $user");
        } else {
            Log::info("[$method] $url - Status: $status - IP: $ip - User: $user");
        }

        return $response;
    }
}