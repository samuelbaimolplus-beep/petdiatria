<?php

namespace App\Modulos\ServiciosEspeciales\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\ServiciosEspeciales\Http\Resources\DetallePaqueteResource;
use App\Modulos\ServiciosEspeciales\Models\DetallePaquete;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class DetallePaqueteController extends Controller
{
    /**
     * Lista de detalle_paquetes con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $detallePaquete = DetallePaquete::with('paquete', 'servicio')
            ->orderByDesc('id_detalle_paquete')
            ->paginate(15);

        return DetallePaqueteResource::collection($detallePaquete);
    }

    /**
     * Detalle de un registro.
     */
    public function show(DetallePaquete $detallePaquete): DetallePaqueteResource
    {
        $detallePaquete->load('paquete', 'servicio');

        return new DetallePaqueteResource($detallePaquete);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request)
    {
        abort(403, 'Guarde el catálogo de paquete completo con sus servicios.');
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, DetallePaquete $detallePaquete)
    {
        abort(403, 'Guarde el catálogo de paquete completo con sus servicios.');
    }

    /**
     * Elimina un registro.
     */
    public function destroy(DetallePaquete $detallePaquete)
    {
        abort(403, 'Guarde el catálogo de paquete completo con sus servicios.');
    }
}
