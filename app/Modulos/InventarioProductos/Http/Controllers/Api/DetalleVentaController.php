<?php

namespace App\Modulos\InventarioProductos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\InventarioProductos\Http\Resources\DetalleVentaResource;
use App\Modulos\InventarioProductos\Models\DetalleVenta;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DetalleVentaController extends Controller
{
    /**
     * Lista de detalle_ventas con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $detalleVenta = DetalleVenta::with('venta', 'producto')
            ->orderByDesc('id_detalle_venta')
            ->paginate(15);

        return DetalleVentaResource::collection($detalleVenta);
    }

    /**
     * Detalle de un registro.
     */
    public function show(DetalleVenta $detalleVenta): DetalleVentaResource
    {
        $detalleVenta->load('venta', 'producto', 'movimientoInventarios');

        return new DetalleVentaResource($detalleVenta);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request): DetalleVentaResource
    {
        $validated = $request->validate([
            'id_venta' => ['required', 'integer', 'exists:ventas,id_venta'],
            'id_producto' => ['required', 'integer', 'exists:productos,id_producto'],
            'cantidad' => ['required', 'numeric', 'min:0.01'],
            'precio_unitario' => ['nullable', 'numeric', 'min:0'],
            'descuento' => ['nullable', 'numeric', 'min:0'],
        ]);

        $venta = \App\Modulos\InventarioProductos\Models\Venta::findOrFail($validated['id_venta']);
        if (in_array(strtoupper($venta->estado ?? ''), ['CANCELADA', 'ANULADA', 'PAGADA', 'CERRADA'], true)) {
            abort(422, 'No se pueden agregar productos a una venta finalizada, pagada o cancelada.');
        }

        $producto = \App\Modulos\InventarioProductos\Models\Producto::findOrFail($validated['id_producto']);
        $user = $request->user();
        $canOverridePrice = $user && $user->hasRole(['SUPER_ADMIN', 'ADMIN', 'ADMINISTRADOR']);

        // SEC-12: El precio unitario proviene del catálogo oficial salvo autorización administrativa explícita
        if (! $canOverridePrice || ! isset($validated['precio_unitario'])) {
            $validated['precio_unitario'] = $producto->precio_venta;
        }

        $detalleVenta = DetalleVenta::create($validated);

        return new DetalleVentaResource($detalleVenta);
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, DetalleVenta $detalleVenta): DetalleVentaResource
    {
        if ($detalleVenta->venta && in_array(strtoupper($detalleVenta->venta->estado ?? ''), ['CANCELADA', 'ANULADA', 'PAGADA', 'CERRADA'], true)) {
            abort(422, 'No se puede modificar detalles de una venta finalizada, pagada o cancelada.');
        }

        $validated = $request->validate([
            'id_venta' => ['sometimes', 'integer', 'exists:ventas,id_venta'],
            'id_producto' => ['sometimes', 'integer', 'exists:productos,id_producto'],
            'cantidad' => ['nullable', 'numeric', 'min:0.01'],
            'precio_unitario' => ['nullable', 'numeric', 'min:0'],
            'descuento' => ['nullable', 'numeric', 'min:0'],
        ]);

        $user = $request->user();
        $canOverridePrice = $user && $user->hasRole(['SUPER_ADMIN', 'ADMIN', 'ADMINISTRADOR']);

        if (! $canOverridePrice && isset($validated['precio_unitario'])) {
            $prodId = $validated['id_producto'] ?? $detalleVenta->id_producto;
            $producto = \App\Modulos\InventarioProductos\Models\Producto::findOrFail($prodId);
            $validated['precio_unitario'] = $producto->precio_venta;
        }

        $detalleVenta->update($validated);

        return new DetalleVentaResource($detalleVenta);
    }

    /**
     * Elimina un registro.
     */
    public function destroy(DetalleVenta $detalleVenta): JsonResponse
    {
        $detalleVenta->delete();

        return response()->json(['message' => 'Detalle venta eliminado']);
    }
}
