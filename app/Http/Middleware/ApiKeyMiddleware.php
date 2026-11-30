<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Log;
use Symfony\Component\HttpFoundation\Response;

class ApiKeyMiddleware
{
    /**
     * Handle an incoming request.
     *
     * @param  \Closure(\Illuminate\Http\Request): (\Symfony\Component\HttpFoundation\Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        $apiKey = $request->header('X-API-Key');
        $expectedKey = config('services.integration.api_key');

        if (empty($apiKey) || empty($expectedKey) || !hash_equals((string)$expectedKey, (string)$apiKey)) {
            Log::warning("Webhook API Key rejeitada (401)", [
                'path' => $request->path(),
                'ip' => $request->ip(),
                'has_header' => !empty($apiKey),
                'expected_configured' => !empty($expectedKey),
            ]);
            return response()->json([
                'error' => 'Unauthorized. Invalid or unconfigured API Key.'
            ], 401);
        }

        return $next($request);
    }
}
