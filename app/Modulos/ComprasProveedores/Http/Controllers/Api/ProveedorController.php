<?php

namespace App\Modulos\ComprasProveedores\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\ComprasProveedores\Http\Resources\ProveedorResource;
use App\Modulos\ComprasProveedores\Models\Proveedor;
use App\Modulos\ComprasProveedores\Services\CatalogoProveedores;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ProveedorController extends Controller
{
    /**
     * Lista de proveedores con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $proveedor = Proveedor::query()
            ->orderByDesc('id_proveedor')
            ->paginate(15);

        return ProveedorResource::collection($proveedor);
    }

    /**
     * Detalle de un registro.
     */
    public function show(Proveedor $proveedor): ProveedorResource
    {
        $proveedor->load('compras');

        return new ProveedorResource($proveedor);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request)
    {
        return new ProveedorResource(app(CatalogoProveedores::class)->guardar($request->all()));
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, Proveedor $proveedor)
    {
        return new ProveedorResource(app(CatalogoProveedores::class)->guardar($request->all(), $proveedor));
    }

    /**
     * Elimina un registro.
     */
    public function destroy(Proveedor $proveedor)
    {
        abort(403, 'Conserve el historial; utilice la desactivación.');
    }
}
