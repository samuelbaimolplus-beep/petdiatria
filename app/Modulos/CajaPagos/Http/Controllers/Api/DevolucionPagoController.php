<?php

namespace App\Modulos\CajaPagos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\CajaPagos\Services\ControlCaja;
use App\Modulos\CajaPagos\Services\SesionesCaja;
use App\Modulos\CajaPagos\Http\Resources\DevolucionPagoResource;
use App\Modulos\CajaPagos\Models\DevolucionPago;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DevolucionPagoController extends Controller
{
    /**
     * Lista de devolucion_pagos con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $devolucionPago = DevolucionPago::with('pago', 'usuario')
            ->orderByDesc('id_devolucion')
            ->paginate(15);

        return DevolucionPagoResource::collection($devolucionPago);
    }

    /**
     * Detalle de un registro.
     */
    public function show(DevolucionPago $devolucionPago): DevolucionPagoResource
    {
        $devolucionPago->load('pago', 'usuario');

        return new DevolucionPagoResource($devolucionPago);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request): DevolucionPagoResource
    {
        $validated = $request->validate([
            'id_pago' => ['required', 'integer', 'exists:pagos,id_pago'],
            'id_usuario' => ['required', 'integer', 'exists:usuarios,id_usuario'],
            'fecha_hora' => ['nullable', 'date'],
            'monto' => ['nullable', 'numeric'],
            'motivo' => ['nullable', 'string'],
            'estado' => ['nullable', 'string', 'max:20'],
        ]);

        $devolucionPago = app(ControlCaja::class)->ejecutar(function () use ($request, $validated) {
            if (! SesionesCaja::disponible() || ! \App\Modulos\CajaPagos\Models\SesionCaja::exists()) {
                return DevolucionPago::create($validated);
            }
            $pago = \App\Modulos\CajaPagos\Models\Pago::with('detallePagos.metodoPago')->findOrFail($validated['id_pago']);
            $metodos = $pago->detallePagos->map(fn ($p) => SesionesCaja::efectivo($p->metodoPago?->nombre))->unique();
            $monto = \App\Modulos\CajaPagos\Services\Moneda::centavos($validated['monto'] ?? 0);
            $previo = \App\Modulos\CajaPagos\Services\Moneda::centavos((string) $pago->devoluciones()->sum('monto'));
            abort_unless($metodos->count() === 1 && $monto > 0 && $monto + $previo <= round($pago->monto_total * 100)
                && $pago->estado !== 'ANULADO', 422, 'La devolución supera el saldo o requiere conciliar métodos distintos.');
            return DevolucionPago::create([
                'id_usuario' => $request->user()->getKey(), 'fecha_hora' => now(), 'estado' => 'COMPLETADO',
            ] + app(SesionesCaja::class)->datosMovimiento($metodos->first()) + $validated);
        });

        return new DevolucionPagoResource($devolucionPago);
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, DevolucionPago $devolucionPago): DevolucionPagoResource
    {
        $validated = $request->validate([
            'id_pago' => ['sometimes', 'integer', 'exists:pagos,id_pago'],
            'id_usuario' => ['sometimes', 'integer', 'exists:usuarios,id_usuario'],
            'fecha_hora' => ['nullable', 'date'],
            'monto' => ['nullable', 'numeric'],
            'motivo' => ['nullable', 'string'],
            'estado' => ['nullable', 'string', 'max:20'],
        ]);

        app(ControlCaja::class)->ejecutar(function () use ($devolucionPago, $validated): void {
            $movimiento = $devolucionPago->fresh();
            abort_if($movimiento->id_cierre || $movimiento->id_sesion_caja, 422, 'Los movimientos vinculados a caja conservan su historial.');
            $devolucionPago->update($validated);
        });

        return new DevolucionPagoResource($devolucionPago);
    }

    /**
     * Elimina un registro.
     */
    public function destroy(DevolucionPago $devolucionPago): JsonResponse
    {
        app(ControlCaja::class)->ejecutar(function () use ($devolucionPago): void {
            $movimiento = $devolucionPago->fresh();
            abort_if($movimiento->id_cierre || $movimiento->id_sesion_caja, 422, 'Los movimientos vinculados a caja conservan su historial.');
            $devolucionPago->delete();
        });

        return response()->json(['message' => 'Devolucion pago eliminado']);
    }
}
