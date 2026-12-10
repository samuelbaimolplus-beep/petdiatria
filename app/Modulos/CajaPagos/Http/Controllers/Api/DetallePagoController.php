<?php

namespace App\Modulos\CajaPagos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\CajaPagos\Services\ControlCaja;
use App\Modulos\CajaPagos\Services\SesionesCaja;
use App\Modulos\CajaPagos\Http\Resources\DetallePagoResource;
use App\Modulos\CajaPagos\Models\DetallePago;
use App\Modulos\CajaPagos\Models\SesionCaja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DetallePagoController extends Controller
{
    /**
     * Lista de detalle_pagos con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $detallePago = DetallePago::with('pago', 'metodoPago')
            ->orderByDesc('id_detalle_pago')
            ->paginate(15);

        return DetallePagoResource::collection($detallePago);
    }

    /**
     * Detalle de un registro.
     */
    public function show(DetallePago $detallePago): DetallePagoResource
    {
        $detallePago->load('pago', 'metodoPago');

        return new DetallePagoResource($detallePago);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request): DetallePagoResource
    {
        $validated = $request->validate([
            'id_pago' => ['required', 'integer', 'exists:pagos,id_pago'],
            'id_metodo_pago' => ['required', 'integer', 'exists:metodos_pago,id_metodo_pago'],
            'monto' => ['nullable', 'numeric'],
            'referencia' => ['nullable', 'string', 'max:100'],
        ]);

        $detallePago = app(ControlCaja::class)->ejecutar(function () use ($validated) {
            $pago = \App\Modulos\CajaPagos\Models\Pago::findOrFail($validated['id_pago']);
            $metodo = \App\Modulos\CajaPagos\Models\MetodoPago::findOrFail($validated['id_metodo_pago']);
            app(SesionesCaja::class)->validarDetalle($pago, SesionesCaja::efectivo($metodo->nombre));

            return DetallePago::create($validated);
        });

        return new DetallePagoResource($detallePago);
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, DetallePago $detallePago): DetallePagoResource
    {
        $validated = $request->validate([
            'id_pago' => ['sometimes', 'integer', 'exists:pagos,id_pago'],
            'id_metodo_pago' => ['sometimes', 'integer', 'exists:metodos_pago,id_metodo_pago'],
            'monto' => ['nullable', 'numeric'],
            'referencia' => ['nullable', 'string', 'max:100'],
        ]);

        app(ControlCaja::class)->ejecutar(function () use ($detallePago, $validated): void {
            $movimiento = $detallePago->pago()->firstOrFail();
            abort_if($movimiento->id_cierre || $movimiento->id_sesion_caja, 422, 'Los movimientos vinculados a caja conservan su historial.');
            if (SesionesCaja::disponible() && SesionCaja::exists()) {
                abort(422, 'Las correcciones de pagos se registran mediante operaciones de caja.');
            }
            $detallePago->update($validated);
        });

        return new DetallePagoResource($detallePago);
    }

    /**
     * Elimina un registro.
     */
    public function destroy(DetallePago $detallePago): JsonResponse
    {
        app(ControlCaja::class)->ejecutar(function () use ($detallePago): void {
            $movimiento = $detallePago->pago()->firstOrFail();
            abort_if($movimiento->id_cierre || $movimiento->id_sesion_caja, 422, 'Los movimientos vinculados a caja conservan su historial.');
            abort_if(SesionesCaja::disponible() && SesionCaja::exists(), 422, 'Las correcciones de pagos se registran mediante operaciones de caja.');
            $detallePago->delete();
        });

        return response()->json(['message' => 'Detalle pago eliminado']);
    }
}
