<?php

namespace App\Modulos\ComprasProveedores\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\ComprasProveedores\Http\Resources\DetalleCompraResource;
use App\Modulos\ComprasProveedores\Models\DetalleCompra;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DetalleCompraController extends Controller
{
    /**
     * Lista de detalle_compras con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $detalleCompra = DetalleCompra::with('compra', 'producto')
            ->orderByDesc('id_detalle_compra')
            ->paginate(15);

        return DetalleCompraResource::collection($detalleCompra);
    }

    /**
     * Detalle de un registro.
     */
    public function show(DetalleCompra $detalleCompra): DetalleCompraResource
    {
        $detalleCompra->load('compra', 'producto', 'lotes', 'movimientoInventarios');

        return new DetalleCompraResource($detalleCompra);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request)
    {
        abort(403, 'Confirme una compra completa; no se modifican sus detalles por separado.');
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, DetalleCompra $detalleCompra)
    {
        abort(403, 'Confirme una compra completa; no se modifican sus detalles por separado.');
    }

    /**
     * Elimina un registro.
     */
    public function destroy(DetalleCompra $detalleCompra)
    {
        abort(403, 'Confirme una compra completa; no se modifican sus detalles por separado.');
    }
}
