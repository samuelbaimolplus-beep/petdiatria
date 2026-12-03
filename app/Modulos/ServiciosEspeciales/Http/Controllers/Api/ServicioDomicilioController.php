<?php

namespace App\Modulos\ServiciosEspeciales\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\ServiciosEspeciales\Http\Controllers\Web\ServicioDomicilioWebController;
use App\Modulos\ServiciosEspeciales\Http\Resources\ServicioDomicilioResource;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ServicioDomicilioController extends Controller
{
    public function index(Request $request): AnonymousResourceCollection
    {
        return ServicioDomicilioResource::collection(ServicioDomicilio::with('cita')
            ->visiblesPara($request->user())->orderByDesc('id_servicio_domicilio')->paginate(15));
    }

    public function show(Request $request, ServicioDomicilio $servicioDomicilio): ServicioDomicilioResource
    {
        abort_unless(ServicioDomicilio::visiblesPara($request->user())->whereKey($servicioDomicilio->getKey())->exists(), 403);

        return new ServicioDomicilioResource($servicioDomicilio->load('cita'));
    }

    public function store(Request $request): ServicioDomicilioResource
    {
        // Reservar la operación completa, con duración, detalles y unidad.
        $domicilio = app(ServicioDomicilioWebController::class)->registrar($request);

        return new ServicioDomicilioResource($domicilio->load('cita'));
    }

    public function update(Request $request, ServicioDomicilio $servicioDomicilio): ServicioDomicilioResource
    {
        $datos = $request->validate([
            'estado' => ['required', 'in:EN_RUTA,EN_DOMICILIO,EN_ATENCION,COMPLETADO,CANCELADO'],
            'id_cita' => ['prohibited'], 'id_vehiculo' => ['prohibited'],
            'direccion' => ['prohibited'], 'referencia' => ['prohibited'],
            'distancia_estimada' => ['prohibited'], 'costo_domicilio' => ['prohibited'],
        ]);
        $servicioDomicilio->cambiarEstado($datos['estado'], $request->user());

        return new ServicioDomicilioResource($servicioDomicilio->load('cita'));
    }

    public function destroy(Request $request, ServicioDomicilio $servicioDomicilio): JsonResponse
    {
        $servicioDomicilio->cambiarEstado('CANCELADO', $request->user());

        return response()->json(['message' => 'Solicitud cancelada; historial conservado.']);
    }
}
