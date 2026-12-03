<?php

namespace App\Modulos\InventarioProductos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\InventarioProductos\Http\Resources\LoteResource;
use App\Modulos\InventarioProductos\Models\Lote;
use App\Modulos\InventarioProductos\Services\AccesoInventario;
use App\Modulos\InventarioProductos\Services\GestionLotes;
use Illuminate\Http\Request;

class LoteController extends Controller
{
    /**
     * Lista de lotes con sus relaciones principales.
     */
    public function index(Request $request)
    {
        $modulo = AccesoInventario::solicitud($request);
        $usos = $modulo === 'petshop' ? ['PETSHOP', 'AMBOS'] : ['MEDICO', 'AMBOS'];

        return LoteResource::collection(Lote::with('producto')->whereHas('producto', fn ($q) => $q->whereIn('uso_catalogo', $usos))->paginate(15));
    }

    /**
     * Detalle de un registro.
     */
    public function show(Request $request, Lote $lote)
    {
        AccesoInventario::modulo($lote->producto, AccesoInventario::solicitud($request));

        return new LoteResource($lote->load('producto', 'movimientoInventarios'));
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request)
    {
        return new LoteResource(app(GestionLotes::class)->guardar(array_merge(['estado' => 'ACTIVO'], $request->all())));
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, Lote $lote)
    {
        return new LoteResource(app(GestionLotes::class)->guardar(array_merge($lote->toArray(), $request->all()), $lote));
    }

    /**
     * Elimina un registro.
     */
    public function destroy(Lote $lote)
    {
        abort(403, 'Los lotes se conservan; utilice una corrección o baja de existencia.');
    }
}
