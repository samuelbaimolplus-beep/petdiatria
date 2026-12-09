<?php

namespace App\Modulos\Integraciones\Http\Controllers\Api;

use App\Modulos\Integraciones\Services\EventosCitaN8n;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class EventoCitaN8nController
{
    public function preferencia(Request $request, EventosCitaN8n $eventos): JsonResponse
    {
        $activo = (bool) $request->validate(['activo' => ['required', 'boolean']])['activo'];
        $eventos->preferencia(
            $request->attributes->get('propietario_n8n')->getKey(), $request->header('X-Petdiatria-Canal'),
            $activo, $request->header('X-Petdiatria-Sesion'),
        );

        return response()->json(['activo' => $activo]);
    }

    public function reclamar(EventosCitaN8n $eventos): JsonResponse
    {
        return response()->json(['entregas' => $eventos->reclamar()]);
    }

    public function resultado(Request $request, EventosCitaN8n $eventos, int $id): JsonResponse
    {
        $datos = $request->validate([
            'reclamo' => ['required', 'uuid'],
            'resultado' => ['required', 'in:ENVIADO,REINTENTAR,FALLO,INCIERTO'],
            'espera' => ['sometimes', 'integer', 'between:0,86400'],
        ]);
        if (config('services.n8n.eventos_cita_activos')) {
            $eventos->resultado($id, $datos['reclamo'], $datos['resultado'], $datos['espera'] ?? 0);
        }

        return response()->json(['registrado' => true]);
    }
}
