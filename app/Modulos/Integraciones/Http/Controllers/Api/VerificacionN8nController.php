<?php

namespace App\Modulos\Integraciones\Http\Controllers\Api;

use App\Modulos\Integraciones\Models\VerificacionN8n;
use App\Modulos\Integraciones\Services\VerificacionPropietario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class VerificacionN8nController
{
    public const CANAL = ['required', 'string', 'regex:/\A(?:telegram:[1-9][0-9]{0,15}|whatsapp:[1-9][0-9]{0,14})\z/', 'max:100'];

    private const IDENTIDAD = [
        'documento' => ['required', 'string', 'max:50'],
        'canal_id' => self::CANAL,
    ];

    public function solicitar(Request $request, VerificacionPropietario $verificacion): JsonResponse
    {
        $datos = $request->validate(self::IDENTIDAD);
        $verificacion->solicitar($datos['documento'], $datos['canal_id']);

        return response()->json(['message' => 'Si podemos verificar tus datos, enviaremos un código al correo registrado. Si no lo recibes, contacta a recepción.'], 202);
    }

    public function confirmar(Request $request, VerificacionPropietario $verificacion): JsonResponse
    {
        $datos = $request->validate(self::IDENTIDAD + [
            'codigo' => ['required', 'string', 'regex:/\A[0-9]{6}\z/'],
        ]);
        $sesion = $verificacion->confirmar($datos['documento'], $datos['canal_id'], $datos['codigo']);

        if ($sesion === null) {
            return response()->json(['message' => 'No pudimos verificar el código. Si necesitas ayuda, contacta a recepción.'], 401);
        }

        return response()->json($sesion);
    }

    public function cerrar(Request $request): JsonResponse
    {
        VerificacionN8n::where('canal_id', $request->header('X-Petdiatria-Canal'))
            ->where('sesion_hash', hash('sha256', $request->header('X-Petdiatria-Sesion')))
            ->update(['sesion_hash' => null, 'sesion_expira_en' => null]);

        return response()->json(['message' => 'Sesión cerrada.']);
    }
}
