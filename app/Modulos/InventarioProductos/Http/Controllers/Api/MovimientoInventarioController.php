<?php

namespace App\Modulos\InventarioProductos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\CajaPagos\Services\Moneda;
use App\Modulos\InventarioProductos\Http\Resources\MovimientoInventarioResource;
use App\Modulos\InventarioProductos\Models\MovimientoInventario;
use App\Modulos\InventarioProductos\Services\AccesoInventario;
use App\Modulos\InventarioProductos\Services\MovimientosInventario;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Validation\ValidationException;

class MovimientoInventarioController extends Controller
{
    /**
     * Lista de movimiento_inventarios con sus relaciones principales.
     */
    public function index(Request $request)
    {
        $usos = AccesoInventario::solicitud($request) === 'petshop' ? ['PETSHOP', 'AMBOS'] : ['MEDICO', 'AMBOS'];

        return MovimientoInventarioResource::collection(MovimientoInventario::with('producto', 'lote', 'usuario', 'detalleCompra', 'detalleVenta', 'usoProductoAtencion')->whereHas('producto', fn ($q) => $q->whereIn('uso_catalogo', $usos))->orderByDesc('id_movimiento')->paginate(15));
    }

    /**
     * Detalle de un registro.
     */
    public function show(Request $request, MovimientoInventario $movimientoInventario)
    {
        AccesoInventario::modulo($movimientoInventario->producto, AccesoInventario::solicitud($request));

        return new MovimientoInventarioResource($movimientoInventario->load('producto', 'lote', 'usuario', 'detalleCompra', 'detalleVenta', 'usoProductoAtencion'));
    }

    /**
     * Registra un nuevo registro.
     */
    /**
     * Registra un nuevo registro vinculándolo al usuario autenticado (SEC-12).
     */
    public function store(Request $request)
    {
        if (! $request->header('Idempotency-Key')) {
            $request->validate(['clave_operacion' => 'required|uuid']);
        }
        $d = $request->all();
        if (($d['tipo_movimiento'] ?? '') === 'SALIDA' && is_numeric($d['cantidad'] ?? null) && $d['cantidad'] < 0) {
            $d['cantidad'] = Moneda::decimal(-Moneda::centavos($d['cantidad']));
        }$r = app(MovimientosInventario::class)->manual($d, AccesoInventario::solicitud($request));

        return new MovimientoInventarioResource(MovimientoInventario::findOrFail($r['id_movimiento']));
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, MovimientoInventario $movimientoInventario)
    {
        abort(403, 'Registre un ajuste con referencia al movimiento original.');
    }

    /**
     * SEC-12: Impide la eliminación de movimientos de stock para proteger la trazabilidad.
     */
    public function destroy(MovimientoInventario $movimientoInventario): JsonResponse
    {
        abort(403, 'Los movimientos de inventario no pueden eliminarse físicamente para preservar la trazabilidad de stock.');
    }

    private function validarSigno(?string $tipo, $cantidad): void
    {
        if (! is_numeric($cantidad) || ! in_array($tipo, ['ENTRADA', 'SALIDA'], true)
            || ($tipo === 'ENTRADA' && (float) $cantidad <= 0)
            || ($tipo === 'SALIDA' && (float) $cantidad >= 0)) {
            throw ValidationException::withMessages([
                'cantidad' => 'La entrada debe ser positiva y la salida negativa.',
            ]);
        }
    }
}
