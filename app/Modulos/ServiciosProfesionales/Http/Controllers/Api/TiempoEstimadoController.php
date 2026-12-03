<?php

namespace App\Modulos\ServiciosProfesionales\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\ServiciosProfesionales\Http\Resources\TiempoEstimadoResource;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use App\Modulos\ServiciosProfesionales\Services\GestionServicios;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class TiempoEstimadoController extends Controller
{
    /**
     * Lista de tiempos_estimados con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $tiempoEstimado = TiempoEstimado::with('servicio', 'especie')
            ->orderByDesc('id_tiempo_estimado')
            ->paginate(15);

        return TiempoEstimadoResource::collection($tiempoEstimado);
    }

    /**
     * Detalle de un registro.
     */
    public function show(TiempoEstimado $tiempoEstimado): TiempoEstimadoResource
    {
        $tiempoEstimado->load('servicio', 'especie', 'ajustesTiempoRaza');

        return new TiempoEstimadoResource($tiempoEstimado);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request)
    {
        $s = Servicio::findOrFail($request->validate(['id_servicio' => 'required|integer|exists:servicios,id_servicio'])['id_servicio']);

        return new TiempoEstimadoResource(app(GestionServicios::class)->regla($s, $request->all()));
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, TiempoEstimado $tiempoEstimado)
    {
        if ($request->filled('id_servicio') && (int) $request->id_servicio !== (int) $tiempoEstimado->id_servicio) {
            abort(422, 'No se traslada una regla a otro servicio.');
        }

        return new TiempoEstimadoResource(app(GestionServicios::class)->regla($tiempoEstimado->servicio, $request->all(), $tiempoEstimado));
    }

    /**
     * Elimina un registro.
     */
    public function destroy(TiempoEstimado $tiempoEstimado)
    {
        app(GestionServicios::class)->eliminar($tiempoEstimado);

        return response()->json(['message' => 'Regla retirada']);
    }
}
