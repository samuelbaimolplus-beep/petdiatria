<?php

namespace App\Modulos\Integraciones\Http\Middleware;

use App\Modulos\Integraciones\Models\VerificacionN8n;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

class AuthenticatePropietarioN8n
{
    public function handle(Request $request, Closure $next): Response
    {
        $token = $request->header('X-Petdiatria-Sesion', '');
        $canal = $request->header('X-Petdiatria-Canal', '');

        $propietario = preg_match('/\A[a-f0-9]{64}\z/', $token) && $canal !== '' && strlen($canal) <= 100
            ? VerificacionN8n::query()->with('propietario')
                ->where('sesion_hash', hash('sha256', $token))
                ->where('canal_id', $canal)
                ->where('sesion_expira_en', '>', now())
                ->first()?->propietario
            : null;

        if ($propietario === null) {
            return response()->json(['message' => 'Se requiere una sesión válida del propietario.'], 401);
        }

        $request->attributes->set('propietario_n8n', $propietario);

        return $next($request);
    }
}
