<?php

namespace App\Modulos\CajaPagos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\CajaPagos\Services\ControlCaja;
use App\Modulos\CajaPagos\Services\SesionesCaja;
use App\Modulos\CajaPagos\Http\Resources\PagoResource;
use App\Modulos\CajaPagos\Models\Pago;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PagoController extends Controller
{
    /**
     * Lista de pagos con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $pago = Pago::with('cuenta', 'cierreCaja')
            ->orderByDesc('id_pago')
            ->paginate(15);

        return PagoResource::collection($pago);
    }

    /**
     * Detalle de un registro.
     */
    public function show(Pago $pago): PagoResource
    {
        $pago->load('cuenta', 'cierreCaja', 'detallePagos', 'aplicaciones', 'pagoAtencions', 'pagoVentas', 'devoluciones');

        return new PagoResource($pago);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request): PagoResource
    {
        $validated = $request->validate([
            'id_cuenta' => ['nullable', 'integer', 'exists:cuentas,id_cuenta'],
            'fecha_hora' => ['nullable', 'date'],
            'estado' => ['nullable', 'string', 'max:20'],
            'observaciones' => ['nullable', 'string'],
        ]);

        // SEC-12: id_cierre se asigna exclusivamente durante el cierre de caja
        unset($validated['id_cierre']);

        $pago = Pago::create($validated);

        return new PagoResource($pago);
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, Pago $pago): PagoResource
    {
        // SEC-12: Si el pago ya fue cerrado en caja, no puede modificarse
        if ($pago->id_cierre !== null) {
            abort(422, 'No se puede modificar un pago que ya fue consolidado en un cierre de caja.');
        }

        $validated = $request->validate([
            'id_cuenta' => ['nullable', 'integer', 'exists:cuentas,id_cuenta'],
            'fecha_hora' => ['nullable', 'date'],
            'estado' => ['nullable', 'string', 'max:20'],
            'observaciones' => ['nullable', 'string'],
        ]);

        unset($validated['id_cierre']);

        app(ControlCaja::class)->ejecutar(function () use ($pago, $validated): void {
            $movimiento = $pago->fresh();
            abort_if($movimiento->id_cierre || $movimiento->id_sesion_caja, 422, 'Los movimientos vinculados a caja conservan su historial.');
            $pago->update($validated);
        });

        return new PagoResource($pago);
    }

    /**
     * SEC-12: Bloquea la eliminación física de registros contables.
     */
    public function destroy(Pago $pago): JsonResponse
    {
        abort(403, 'Los registros de pago no pueden eliminarse físicamente para garantizar la trazabilidad contable.');
    }
}
