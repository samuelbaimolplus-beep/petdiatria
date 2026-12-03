<?php

namespace App\Modulos\GestionClinica\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\GestionClinica\Http\Resources\MedicamentoResource;
use App\Modulos\GestionClinica\Models\Medicamento;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\InventarioProductos\Services\CatalogoProductos;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class MedicamentoController extends Controller
{
    /**
     * Lista de medicamentos con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $medicamento = Medicamento::with('producto')
            ->orderByDesc('id_producto')
            ->paginate(15);

        return MedicamentoResource::collection($medicamento);
    }

    /**
     * Detalle de un registro.
     */
    public function show(Medicamento $medicamento): MedicamentoResource
    {
        $medicamento->load('producto', 'detalleRecetas');

        return new MedicamentoResource($medicamento);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request)
    {
        $v = $request->validate(['id_producto' => 'required|integer|exists:productos,id_producto']);
        $p = Producto::findOrFail($v['id_producto']);
        app(CatalogoProductos::class)->guardar(array_merge($request->all(), ['tipo' => 'MEDICAMENTO']), 'inventario', $p);

        return new MedicamentoResource($p->fresh()->medicamento);
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, Medicamento $medicamento)
    {
        app(CatalogoProductos::class)->guardar(array_merge($request->all(), ['tipo' => 'MEDICAMENTO']), 'inventario', $medicamento->producto);

        return new MedicamentoResource($medicamento->fresh());
    }

    /**
     * Elimina un registro.
     */
    public function destroy(Medicamento $medicamento)
    {
        abort(403, 'Se conserva la información médica histórica.');
    }
}
