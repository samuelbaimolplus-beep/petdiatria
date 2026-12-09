<?php

namespace App\Modulos\Integraciones\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticateN8n
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = config('services.n8n.token');

        $request->headers->set('Accept', 'application/json');

        if (! is_string($token) || $token === '' || ! hash_equals($token, $request->bearerToken() ?? '')) {
            return response()->json([
                'message' => 'No autorizado.',
            ], 401);
        }

        $response = $next($request);
        $response->headers->set('Cache-Control', 'no-store, private');

        return $response;
    }
}
