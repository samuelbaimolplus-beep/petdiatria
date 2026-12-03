<?php

namespace App\Modulos\ComprasProveedores\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\ComprasProveedores\Http\Resources\CompraResource;
use App\Modulos\ComprasProveedores\Models\Compra;
use App\Modulos\ComprasProveedores\Services\RegistrarCompra;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CompraController extends Controller
{
    /**
     * Lista de compras con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $compra = Compra::with('proveedor')
            ->orderByDesc('id_compra')
            ->paginate(15);

        return CompraResource::collection($compra);
    }

    /**
     * Detalle de un registro.
     */
    public function show(Compra $compra): CompraResource
    {
        $compra->load('proveedor', 'detalleCompras');

        return new CompraResource($compra);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request)
    {
        if (! $request->header('Idempotency-Key')) {
            $request->validate(['clave_operacion' => 'required|uuid']);
        }
        $d = $request->all();
        $d['fecha'] = $d['fecha'] ?? substr((string) ($d['fecha_hora'] ?? ''), 0, 10);

        return new CompraResource(app(RegistrarCompra::class)->confirmar($d));
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, Compra $compra)
    {
        abort(403, 'Las compras confirmadas se conservan; registre un ajuste de inventario.');
    }

    /**
     * Elimina un registro.
     */
    public function destroy(Compra $compra)
    {
        abort(403, 'Las compras confirmadas se conservan; registre un ajuste de inventario.');
    }
}
