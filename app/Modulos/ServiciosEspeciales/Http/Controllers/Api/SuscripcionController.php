<?php

namespace App\Modulos\ServiciosEspeciales\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\ServiciosEspeciales\Http\Resources\SuscripcionResource;
use App\Modulos\ServiciosEspeciales\Models\Suscripcion;
use App\Modulos\ServiciosEspeciales\Services\AccesoSuscripciones;
use App\Modulos\ServiciosEspeciales\Services\ProponerSuscripcion;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class SuscripcionController extends Controller
{
    /**
     * Lista de suscripciones con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $suscripcion = Suscripcion::with('paciente', 'paquete')
            ->orderByDesc('id_suscripcion')
            ->paginate(15);

        return SuscripcionResource::collection($suscripcion);
    }

    /**
     * Detalle de un registro.
     */
    public function show(Suscripcion $suscripcion): SuscripcionResource
    {
        $suscripcion->load('paciente', 'paquete');

        return new SuscripcionResource($suscripcion);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request): SuscripcionResource
    {
        abort_unless(AccesoSuscripciones::recepcion($request->user()), 403);

        return new SuscripcionResource(app(ProponerSuscripcion::class)->guardar($request->all()));
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, Suscripcion $suscripcion): SuscripcionResource
    {
        abort(403, 'Use el flujo de contratación de suscripciones.');
    }

    /**
     * Elimina un registro.
     */
    public function destroy(Suscripcion $suscripcion): JsonResponse
    {
        abort(403, 'Se conserva el historial de suscripciones.');
    }
}
