<?php

namespace App\Modulos\Integraciones\Http\Controllers\Api;

use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\Integraciones\Services\EntregarRecordatoriosN8n;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class NotificacionN8nController
{
    public function preferencia(Request $request): JsonResponse
    {
        $activo = $request->validate(['activo' => ['required', 'boolean']])['activo'];
        /** @var Propietario $propietario */
        $propietario = $request->attributes->get('propietario_n8n');
        $canal = $request->header('X-Petdiatria-Canal');
        abort_unless(str_starts_with($canal, 'telegram:'), 409, 'Los avisos programados solo admiten Telegram.');
        if ($activo) {
            DB::table('n8n_canales_recordatorio')->upsert([[
                'canal_id' => $canal,
                'id_propietario' => $propietario->getKey(),
                'activo' => true,
                'created_at' => now(),
                'updated_at' => now(),
            ]], ['canal_id'], ['id_propietario', 'activo', 'updated_at']);
        } else {
            DB::table('n8n_canales_recordatorio')->where('canal_id', $canal)->where('id_propietario', $propietario->getKey())
                ->update(['activo' => false, 'updated_at' => now()]);
        }

        return response()->json(['activo' => (bool) $activo, 'envios_habilitados' => (bool) config('services.n8n.recordatorios_activos')]);
    }

    public function reclamar(EntregarRecordatoriosN8n $entregar): JsonResponse
    {
        return response()->json(['entregas' => $entregar->reclamar()]);
    }

    public function resultado(Request $request, EntregarRecordatoriosN8n $entregar, int $id): JsonResponse
    {
        $datos = $request->validate(['enviado' => ['required', 'boolean']]);
        $entregar->resultado($id, (bool) $datos['enviado']);

        return response()->json(['registrado' => true]);
    }
}
