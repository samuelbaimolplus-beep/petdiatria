<?php

namespace App\Modulos\Integraciones\Http\Controllers\Api;

use App\Modulos\Integraciones\Services\ConversacionRecepcionN8n;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ConversacionRecepcionN8nController
{
    public function entrada(Request $request, ConversacionRecepcionN8n $chat): JsonResponse
    {
        if (! config('services.n8n.recepcion_chat_activo')) {
            return response()->json(['derivado' => false]);
        }

        $datos = $request->validate([
            'canal_id' => VerificacionN8nController::CANAL,
            'evento' => ['required', 'string', 'regex:/\A[0-9]{1,18}\z/'],
            'texto' => ['present', 'nullable', 'string', 'max:4096'],
        ]);
        $canal = $datos['canal_id'];

        return response()->json(['derivado' => $chat->recibir($canal, 'entrada:'.$canal.':'.$datos['evento'], $datos['texto'] ?? '')]);
    }

    public function reclamar(ConversacionRecepcionN8n $chat): JsonResponse
    {
        return response()->json(['entregas' => config('services.n8n.recepcion_chat_activo') ? $chat->reclamar() : []]);
    }

    public function resultado(Request $request, ConversacionRecepcionN8n $chat, int $id): JsonResponse
    {
        $datos = $request->validate([
            'reclamo' => ['required', 'uuid'],
            'resultado' => ['required', 'in:ENVIADO,REINTENTAR,FALLO,INCIERTO'],
            'espera' => ['sometimes', 'integer', 'between:0,86400'],
        ]);
        if (config('services.n8n.recepcion_chat_activo')) {
            $chat->resultado($id, $datos['reclamo'], $datos['resultado'], $datos['espera'] ?? 0);
        }

        return response()->json(['registrado' => true]);
    }
}
