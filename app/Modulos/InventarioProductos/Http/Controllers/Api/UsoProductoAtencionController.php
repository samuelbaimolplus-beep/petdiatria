<?php

namespace App\Modulos\InventarioProductos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\InventarioProductos\Http\Resources\UsoProductoAtencionResource;
use App\Modulos\InventarioProductos\Models\UsoProductoAtencion;
use App\Modulos\InventarioProductos\Services\MovimientosInventario;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class UsoProductoAtencionController extends Controller
{
    /**
     * Lista de uso_producto_atencions con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $usoProductoAtencion = UsoProductoAtencion::with('atencion', 'producto')
            ->orderByDesc('id_uso')
            ->paginate(15);

        return UsoProductoAtencionResource::collection($usoProductoAtencion);
    }

    /**
     * Detalle de un registro.
     */
    public function show(UsoProductoAtencion $usoProductoAtencion): UsoProductoAtencionResource
    {
        $usoProductoAtencion->load('atencion', 'producto', 'administracionMedicamento', 'movimientoInventarios');

        return new UsoProductoAtencionResource($usoProductoAtencion);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request)
    {
        if (! $request->header('Idempotency-Key')) {
            $request->validate(['clave_operacion' => 'required|uuid']);
        }

        return new UsoProductoAtencionResource(app(MovimientosInventario::class)->consumir($request->all()));
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, UsoProductoAtencion $usoProductoAtencion)
    {
        abort(403, 'El consumo y sus movimientos se conservan; una corrección debe quedar trazada.');
    }

    /**
     * Elimina un registro.
     */
    public function destroy(UsoProductoAtencion $usoProductoAtencion)
    {
        abort(403, 'El consumo y sus movimientos se conservan; una corrección debe quedar trazada.');
    }
}
