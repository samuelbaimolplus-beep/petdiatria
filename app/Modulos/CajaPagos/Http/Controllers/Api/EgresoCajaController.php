<?php

namespace App\Modulos\CajaPagos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\CajaPagos\Services\ControlCaja;
use App\Modulos\CajaPagos\Services\SesionesCaja;
use App\Modulos\CajaPagos\Http\Resources\EgresoCajaResource;
use App\Modulos\CajaPagos\Models\EgresoCaja;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class EgresoCajaController extends Controller
{
    /**
     * Lista de egresos de caja chica.
     */
    public function index(): AnonymousResourceCollection
    {
        $egresos = EgresoCaja::with('usuario')
            ->orderByDesc('id_egreso')
            ->paginate(15);

        return EgresoCajaResource::collection($egresos);
    }

    /**
     * Detalle de un registro.
     */
    public function show(EgresoCaja $egresoCaja): EgresoCajaResource
    {
        $egresoCaja->load('usuario', 'cierre');

        return new EgresoCajaResource($egresoCaja);
    }

    /**
     * Registra un nuevo egreso de caja.
     */
    public function store(Request $request): EgresoCajaResource
    {
        $validated = $request->validate([
            'id_usuario' => ['required', 'integer', 'exists:usuarios,id_usuario'],
            'id_cierre' => ['nullable', 'integer', 'exists:cierre_cajas,id_cierre'],
            'monto' => ['required', 'numeric', 'min:0.01'],
            'concepto' => ['required', 'string', 'max:255'],
            'categoria' => ['required', 'string', 'max:100'],
            'comprobante' => ['nullable', 'string', 'max:100'],
            'fecha_hora' => ['nullable', 'date'],
        ]);

        if (empty($validated['fecha_hora'])) {
            $validated['fecha_hora'] = now();
        }

        $egreso = app(ControlCaja::class)->ejecutar(fn () => EgresoCaja::create(
            app(SesionesCaja::class)->datosMovimiento(true) + $validated
        ));

        return new EgresoCajaResource($egreso);
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, EgresoCaja $egresoCaja): EgresoCajaResource
    {
        $validated = $request->validate([
            'id_usuario' => ['sometimes', 'integer', 'exists:usuarios,id_usuario'],
            'id_cierre' => ['nullable', 'integer', 'exists:cierre_cajas,id_cierre'],
            'monto' => ['sometimes', 'numeric', 'min:0.01'],
            'concepto' => ['sometimes', 'string', 'max:255'],
            'categoria' => ['sometimes', 'string', 'max:100'],
            'comprobante' => ['nullable', 'string', 'max:100'],
            'fecha_hora' => ['sometimes', 'date'],
        ]);

        app(ControlCaja::class)->ejecutar(function () use ($egresoCaja, $validated): void {
            $movimiento = $egresoCaja->fresh();
            abort_if($movimiento->id_cierre || $movimiento->id_sesion_caja, 422, 'Los movimientos vinculados a caja conservan su historial.');
            $egresoCaja->update($validated);
        });

        return new EgresoCajaResource($egresoCaja);
    }

    /**
     * Elimina un registro.
     */
    public function destroy(EgresoCaja $egresoCaja): JsonResponse
    {
        app(ControlCaja::class)->ejecutar(function () use ($egresoCaja): void {
            $movimiento = $egresoCaja->fresh();
            abort_if($movimiento->id_cierre || $movimiento->id_sesion_caja, 422, 'Los movimientos vinculados a caja conservan su historial.');
            $egresoCaja->delete();
        });

        return response()->json([
            'message' => 'Egreso de caja eliminado correctamente.',
        ]);
    }
}
