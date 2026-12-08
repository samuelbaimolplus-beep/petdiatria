<?php

namespace App\Modulos\AgendaAtencion\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\AgendaAtencion\Http\Resources\AtencionServicioResource;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\AtencionServicio;
use App\Modulos\AgendaAtencion\Services\ImporteServicioAtencion;
use App\Modulos\AgendaAtencion\Services\ServicioParaAtencion;
use App\Modulos\CajaPagos\Services\ControlCaja;
use App\Modulos\CajaPagos\Services\DescuentoManual;
use App\Modulos\CajaPagos\Services\Moneda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class AtencionServicioController extends Controller
{
    /**
     * Lista de atencion_servicios con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $atencionServicio = AtencionServicio::with('atencion', 'servicio')
            ->orderByDesc('id_atencion_servicio')
            ->paginate(15);

        return AtencionServicioResource::collection($atencionServicio);
    }

    /**
     * Detalle de un registro.
     */
    public function show(AtencionServicio $atencionServicio): AtencionServicioResource
    {
        $atencionServicio->load('atencion', 'servicio');

        return new AtencionServicioResource($atencionServicio);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request): AtencionServicioResource
    {
        $validated = $request->validate([
            'id_atencion' => ['required', 'integer', 'exists:atenciones,id_atencion'],
            'id_servicio' => ['required', 'integer', 'exists:servicios,id_servicio'],
            'cantidad' => ['sometimes', 'required', ...ImporteServicioAtencion::CANTIDAD],
            'precio_unitario' => ['sometimes', 'required', ...ImporteServicioAtencion::IMPORTE],
            'descuento' => ['nullable', ...ImporteServicioAtencion::IMPORTE],
        ]);

        $atencionServicio = app(ControlCaja::class)->ejecutar(function () use ($validated, $request) {
            $atencion = Atencion::whereKey($validated['id_atencion'])->lockForUpdate()->firstOrFail();
            $servicio = app(ServicioParaAtencion::class)->obtenerActivo((int) $validated['id_servicio']);
            $servicio->validarEspecie($atencion->paciente?->raza?->especie, 'id_servicio');
            $precioCatalogo = $servicio->precioParaEspecie($atencion->paciente?->raza?->id_especie);
            $linea = $validated + [
                'cantidad' => 1,
                'precio_unitario' => $precioCatalogo,
            ];
            if (Moneda::centavos($linea['precio_unitario']) < Moneda::centavos($precioCatalogo)) {
                DescuentoManual::autorizar($request->user(), 'precio_unitario');
            }
            ImporteServicioAtencion::validar($linea, $request->user());
            $detalle = AtencionServicio::create($linea);
            $atencion->update(['total_final' => ImporteServicioAtencion::total($atencion)]);

            return $detalle;
        });


        return new AtencionServicioResource($atencionServicio);
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, AtencionServicio $atencionServicio): AtencionServicioResource
    {
        $validated = $request->validate([
            'id_atencion' => ['sometimes', 'integer', 'exists:atenciones,id_atencion'],
            'id_servicio' => ['sometimes', 'integer', 'exists:servicios,id_servicio'],
            'cantidad' => ['sometimes', 'required', ...ImporteServicioAtencion::CANTIDAD],
            'precio_unitario' => ['sometimes', 'required', ...ImporteServicioAtencion::IMPORTE],
            'descuento' => ['nullable', ...ImporteServicioAtencion::IMPORTE],
        ]);

        $atencionServicio = app(ControlCaja::class)->ejecutar(function () use ($validated, $atencionServicio, $request) {
            $actual = AtencionServicio::whereKey($atencionServicio->getKey())->lockForUpdate()->firstOrFail();
            $linea = $validated + $actual->getAttributes();
            $origen = Atencion::whereKey($actual->id_atencion)->lockForUpdate()->firstOrFail();
            $destino = $origen;
            if ((int) $linea['id_atencion'] !== (int) $origen->getKey()) {
                $destino = Atencion::whereKey($linea['id_atencion'])->lockForUpdate()->firstOrFail();
            }
            if ((int) $linea['id_servicio'] !== (int) $actual->id_servicio || $destino !== $origen) {
                app(ServicioParaAtencion::class)->obtenerActivo((int) $linea['id_servicio'])
                    ->validarEspecie($destino->paciente?->raza?->especie, 'id_servicio');
            }
            $linea['precio_unitario'] ??= 0;
            if (Moneda::centavos($linea['precio_unitario']) < Moneda::centavos($actual->precio_unitario ?? 0)) {
                DescuentoManual::autorizar($request->user(), 'precio_unitario');
            }
            ImporteServicioAtencion::validar($linea, $request->user(), anterior: $actual);
            $actual->update($validated);
            $origen->update(['total_final' => ImporteServicioAtencion::total($origen)]);
            if ($destino !== $origen) {
                $destino->update(['total_final' => ImporteServicioAtencion::total($destino)]);
            }

            return $actual;
        });


        return new AtencionServicioResource($atencionServicio);
    }

    /**
     * Elimina un registro.
     */
    public function destroy(AtencionServicio $atencionServicio): JsonResponse
    {
        app(ControlCaja::class)->ejecutar(function () use ($atencionServicio) {
            $actual = AtencionServicio::whereKey($atencionServicio->getKey())->lockForUpdate()->firstOrFail();
            $atencion = Atencion::whereKey($actual->id_atencion)->lockForUpdate()->firstOrFail();
            $actual->delete();
            $atencion->update(['total_final' => ImporteServicioAtencion::total($atencion)]);
        });

        return response()->json(['message' => 'Atencion servicio eliminado']);
    }
}
