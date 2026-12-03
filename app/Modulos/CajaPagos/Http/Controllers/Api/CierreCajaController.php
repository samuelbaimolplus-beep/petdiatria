<?php

namespace App\Modulos\CajaPagos\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\CajaPagos\Http\Resources\CierreCajaResource;
use App\Modulos\CajaPagos\Models\CierreCaja;
use App\Modulos\CajaPagos\Services\CierrePeriodo;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class CierreCajaController extends Controller
{
    /**
     * Lista de cierre_cajas con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $cierreCaja = CierreCaja::with('usuario')
            ->orderByDesc('id_cierre')
            ->paginate(15);

        return CierreCajaResource::collection($cierreCaja);
    }

    /**
     * Detalle de un registro.
     */
    public function show(CierreCaja $cierreCaja): CierreCajaResource
    {
        $cierreCaja->load('usuario', 'pagos');

        return new CierreCajaResource($cierreCaja);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request): CierreCajaResource
    {
        return new CierreCajaResource(app(CierrePeriodo::class)->cerrar($request->user(), $request->all()));
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, CierreCaja $cierreCaja): CierreCajaResource
    {
        abort(403, 'Los cierres consolidados no se modifican.');
    }

    /**
     * Elimina un registro.
     */
    public function destroy(CierreCaja $cierreCaja): JsonResponse
    {
        abort(403, 'Los cierres consolidados no se eliminan.');
    }
}
