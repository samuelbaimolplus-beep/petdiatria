<?php

namespace App\Modulos\Integraciones\Http\Controllers\Api;

use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Crypt;

class EstadoConversacionN8nController
{
    public function sellar(Request $request): JsonResponse
    {
        $valido = $request->validate([
            'canal_id' => VerificacionN8nController::CANAL,
            'estado' => ['required', 'string', 'json', 'max:24000'],
            'vence' => ['required', 'date', 'after:now'],
        ]);
        $vencimiento = min(strtotime($valido['vence']), now()->addMinutes(31)->getTimestamp());

        return response()->json(['estado' => Crypt::encryptString(json_encode([
            'canal_id' => $valido['canal_id'],
            'vence' => $vencimiento,
            'estado' => $valido['estado'],
        ], JSON_THROW_ON_ERROR))]);
    }

    public function abrir(Request $request): JsonResponse
    {
        $valido = $request->validate([
            'canal_id' => VerificacionN8nController::CANAL,
            'estado' => ['required', 'string', 'max:65000'],
        ]);

        try {
            $datos = json_decode(Crypt::decryptString($valido['estado']), true, 16, JSON_THROW_ON_ERROR);
        } catch (DecryptException|\JsonException) {
            return response()->json(['estado' => null]);
        }

        if (($datos['canal_id'] ?? null) !== $valido['canal_id'] || ($datos['vence'] ?? 0) <= now()->getTimestamp()) {
            return response()->json(['estado' => null]);
        }

        return response()->json(['estado' => $datos['estado']]);
    }
}
