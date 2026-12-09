<?php

namespace App\Modulos\Integraciones\Http\Controllers\Api;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\Integraciones\Models\SolicitudCitaN8n;
use App\Modulos\Integraciones\Services\ReservarCitaN8n;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class RecepcionN8nController
{
    public function index(Request $request): JsonResponse
    {
        self::autorizar($request);

        return response()->json(SolicitudCitaN8n::where('estado', 'PENDIENTE')
            ->with(['mascota:id_paciente,nombre', 'servicio:id_servicio,nombre'])
            ->orderBy('inicio')->paginate(25));
    }

    public function aprobar(Request $request, ReservarCitaN8n $reservar, int $id): JsonResponse
    {
        self::autorizar($request);

        return response()->json($reservar->aprobar($id));
    }

    public function rechazar(Request $request, ReservarCitaN8n $reservar, int $id): JsonResponse
    {
        self::autorizar($request);
        $reservar->rechazar($id);

        return response()->json(['estado' => 'RECHAZADA']);
    }

    public function otroHorario(Request $request, ReservarCitaN8n $reservar, int $id): JsonResponse
    {
        self::autorizar($request);
        return response()->json(['registrado' => $reservar->pedirOtroHorario($id)]);
    }

    public function modalidad(Request $request, int $id): JsonResponse
    {
        abort_unless($request->user()?->hasRole(['ADMIN', 'SUPER_ADMIN']), 403);
        $datos = $request->validate(['modalidad' => ['required', 'in:AUTOMATICA,APROBACION,PRESENCIAL']]);
        DB::transaction(function () use ($datos, $id): void {
            $servicio = Servicio::lockForUpdate()->findOrFail($id);
            $servicio->modalidad_reserva_n8n = $datos['modalidad'];
            $servicio->save();
        });

        return response()->json($datos);
    }

    public static function autorizar(Request $request): void
    {
        abort_unless(self::puedeGestionar($request->user()), 403);
    }

    public static function puedeGestionar(?Usuario $usuario): bool
    {
        return $usuario !== null && $usuario->hasRole(['ADMIN', 'SUPER_ADMIN', 'RECEPCION'])
            && $usuario->canAccessModule('citas', 'write');
    }
}
