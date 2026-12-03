<?php

namespace App\Modulos\ServiciosEspeciales\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\ServiciosEspeciales\Http\Resources\PaqueteResource;
use App\Modulos\ServiciosEspeciales\Models\Paquete;
use App\Modulos\ServiciosEspeciales\Services\GestionPaquetes;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class PaqueteController extends Controller
{
    /**
     * Lista de paquetes con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $paquete = Paquete::with('detallePaquetes')
            ->orderByDesc('id_paquete')
            ->paginate(15);

        return PaqueteResource::collection($paquete);
    }

    /**
     * Detalle de un registro.
     */
    public function show(Paquete $paquete): PaqueteResource
    {
        $paquete->load('detallePaquetes', 'suscripciones');

        return new PaqueteResource($paquete);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request)
    {
        return new PaqueteResource(app(GestionPaquetes::class)->guardar($request->all()));
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, Paquete $paquete)
    {
        return new PaqueteResource(app(GestionPaquetes::class)->guardar($request->all(), $paquete));
    }

    /**
     * Elimina un registro.
     */
    public function destroy(Paquete $paquete)
    {
        abort(403, 'Conserve el historial; utilice la desactivación.');
    }
}
