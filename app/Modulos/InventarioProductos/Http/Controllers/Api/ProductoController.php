<?php

namespace App\Modulos\InventarioProductos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\InventarioProductos\Http\Resources\ProductoResource;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\InventarioProductos\Services\AccesoInventario;
use App\Modulos\InventarioProductos\Services\CatalogoProductos;
use App\Modulos\InventarioProductos\Services\Existencias;
use Illuminate\Http\Request;

class ProductoController extends Controller
{
    /**
     * Lista de productos con sus medicamentos asociados.
     */
    public function index(Request $request)
    {
        $m = AccesoInventario::solicitud($request);
        $usos = $m === 'petshop' ? ['PETSHOP', 'AMBOS'] : ['MEDICO', 'AMBOS'];

        return ProductoResource::collection(Existencias::lectura(Producto::with('medicamento'))->whereIn('uso_catalogo', $usos)->paginate(15));
    }

    /**
     * Detalle de un producto con sus lotes.
     */
    public function show(Request $request, Producto $producto)
    {
        AccesoInventario::modulo($producto, AccesoInventario::solicitud($request));

        return new ProductoResource($producto->load('medicamento', 'lotes'));
    }

    /**
     * Registra un nuevo producto.
     */
    public function store(Request $request)
    {
        return new ProductoResource(app(CatalogoProductos::class)->guardar($request->all(), AccesoInventario::solicitud($request)));
    }

    /**
     * Actualiza un producto existente.
     */
    public function update(Request $request, Producto $producto)
    {
        return new ProductoResource(app(CatalogoProductos::class)->guardar($request->all(), AccesoInventario::solicitud($request), $producto));
    }

    /**
     * Elimina un producto.
     */
    public function destroy(Producto $producto)
    {
        abort(403, 'El producto no se elimina; cambie su estado a INACTIVO.');
    }
}
