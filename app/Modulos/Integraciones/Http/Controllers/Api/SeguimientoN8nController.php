<?php

namespace App\Modulos\Integraciones\Http\Controllers\Api;

use App\Modulos\AgendaAtencion\Models\Recordatorio;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\ServiciosEspeciales\Models\Suscripcion;
use App\Modulos\ServiciosEspeciales\Services\ConsumoSuscripcion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class SeguimientoN8nController
{
    public function suscripciones(Request $request): JsonResponse
    {
        $suscripciones = Suscripcion::whereIn('id_paciente', $this->propietario($request)->pacientes()->select('id_paciente'))
            ->with(['paciente:id_paciente,nombre', 'paquete:id_paquete,nombre'])
            ->orderByDesc('fecha_fin')->limit(25)
            ->get(['id_suscripcion', 'id_paciente', 'id_paquete', 'fecha_inicio', 'fecha_fin', 'estado']);

        return response()->json(['suscripciones' => $suscripciones]);
    }

    public function suscripcion(Request $request, ConsumoSuscripcion $consumo, int $id): JsonResponse
    {
        $suscripcion = Suscripcion::whereIn('id_paciente', $this->propietario($request)->pacientes()->select('id_paciente'))
            ->with(['paciente:id_paciente,nombre', 'paquete.detallePaquetes'])->findOrFail($id);
        return response()->json($consumo->detalle($suscripcion) + [
            'paquete' => ['nombre' => $suscripcion->paquete->nombre],
            'paciente' => $suscripcion->paciente,
            'estado' => $suscripcion->estado,
            'fecha_inicio' => $suscripcion->fecha_inicio,
            'fecha_fin' => $suscripcion->fecha_fin,
        ]);
    }

    public function recordatorios(Request $request): JsonResponse
    {
        $recordatorios = Recordatorio::whereIn('id_paciente', $this->propietario($request)->pacientes()->select('id_paciente'))
            ->where('estado', 'PENDIENTE')->where('fecha_hora_programada', '>=', now())
            ->with('paciente:id_paciente,nombre')->orderBy('fecha_hora_programada')->limit(25)
            ->get(['id_paciente', 'tipo', 'fecha_hora_programada']);

        return response()->json(['recordatorios' => $recordatorios]);
    }

    private function propietario(Request $request): Propietario
    {
        return $request->attributes->get('propietario_n8n');
    }
}
