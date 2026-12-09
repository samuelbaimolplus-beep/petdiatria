<?php

namespace App\Modulos\ServiciosEspeciales\Http\Middleware;

use App\Modulos\ServiciosEspeciales\Services\AccesoSuscripciones;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class CheckSubscriptionReception
{
    public function handle(Request $request, Closure $next): Response
    {
        abort_unless(AccesoSuscripciones::recepcion($request->user()), 403);

        return $next($request);
    }
}
