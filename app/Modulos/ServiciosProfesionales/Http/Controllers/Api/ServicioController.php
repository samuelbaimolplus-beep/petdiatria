<?php

namespace App\Modulos\ServiciosProfesionales\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\ServiciosProfesionales\Http\Resources\ServicioResource;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Services\GestionServicios;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class ServicioController extends Controller
{
    /**
     * Lista de servicios con sus tiempos estimados por especie.
     */
    public function index(): AnonymousResourceCollection
    {
        $servicios = Servicio::with('tiemposEstimados.especie')
            ->orderBy('nombre')
            ->paginate(15);

        return ServicioResource::collection($servicios);
    }

    /**
     * Detalle de un servicio.
     */
    public function show(Servicio $servicio): ServicioResource
    {
        $servicio->load('tiemposEstimados.especie', 'profesionales.persona');

        return new ServicioResource($servicio);
    }

    /**
     * Registra un nuevo servicio.
     */
    public function store(Request $request)
    {
        return new ServicioResource(app(GestionServicios::class)->guardar($request->all()));
    }

    /**
     * Actualiza un servicio existente.
     */
    public function update(Request $request, Servicio $servicio)
    {
        return new ServicioResource(app(GestionServicios::class)->guardar($request->all(), $servicio));
    }

    /**
     * Elimina un servicio.
     */
    public function destroy(Servicio $servicio)
    {
        abort(403, 'Conserve el historial; utilice la desactivación.');
    }
}
