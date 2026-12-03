<?php

namespace App\Http\Middleware;

use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class SecurityHeadersMiddleware
{
    /**
     * Handle an incoming request and attach essential security headers.
     *
     * @param  Closure(Request): (Response)  $next
     */
    public function handle(Request $request, Closure $next): Response
    {
        /** @var Response $response */
        $response = $next($request);

        // SEC: Prevenir Clickjacking (CWE-1021)
        $response->headers->set('X-Frame-Options', 'SAMEORIGIN');

        // SEC: Prevenir MIME Sniffing
        $response->headers->set('X-Content-Type-Options', 'nosniff');

        // SEC: Protección XSS para navegadores legacy
        $response->headers->set('X-XSS-Protection', '1; mode=block');

        // SEC: Control de cabecera Referer
        if ($response->headers->get('Referrer-Policy') !== 'no-referrer') {
            $response->headers->set('Referrer-Policy', 'strict-origin-when-cross-origin');
        }

        // SEC: Restricción de permisos y APIs del navegador
        $microfono = $request->user() ? '(self)' : '()';
        $response->headers->set('Permissions-Policy', 'camera=(), microphone='.$microfono.', geolocation=()');

        // SEC-10: Strict-Transport-Security (HSTS)
        if ($request->isSecure()) {
            $response->headers->set('Strict-Transport-Security', 'max-age=31536000; includeSubDomains');
        }

        // SEC-24: Content Security Policy robusta y restringida
        $connectSrc = app()->isLocal() ? "'self' ws:" : "'self'";
        $csp = "default-src 'self'; "
            ."script-src 'self' 'unsafe-inline' 'unsafe-eval' https://cdn.jsdelivr.net; "
            ."style-src 'self' 'unsafe-inline'; "
            ."font-src 'self' data:; "
            ."img-src 'self' data: blob:; "
            ."connect-src {$connectSrc}; "
            .($request->user() ? "worker-src 'self' blob:; " : '')
            ."object-src 'none'; "
            ."base-uri 'self'; "
            ."form-action 'self'; "
            ."frame-ancestors 'self';";
        $response->headers->set('Content-Security-Policy', $csp);

        return $response;
    }
}
