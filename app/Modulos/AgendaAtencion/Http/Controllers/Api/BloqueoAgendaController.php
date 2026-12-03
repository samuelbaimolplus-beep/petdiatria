<?php

namespace App\Modulos\AgendaAtencion\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\AgendaAtencion\Http\Resources\BloqueoAgendaResource;
use App\Modulos\AgendaAtencion\Models\BloqueoAgenda;
use App\Modulos\AgendaAtencion\Services\GestionAgenda;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class BloqueoAgendaController extends Controller
{
    /**
     * Lista de bloqueo_agendas con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $bloqueoAgenda = BloqueoAgenda::with('profesional')
            ->orderByDesc('id_bloqueo')
            ->paginate(15);

        return BloqueoAgendaResource::collection($bloqueoAgenda);
    }

    /**
     * Detalle de un registro.
     */
    public function show(BloqueoAgenda $bloqueoAgenda): BloqueoAgendaResource
    {
        $bloqueoAgenda->load('profesional');

        return new BloqueoAgendaResource($bloqueoAgenda);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request): BloqueoAgendaResource
    {
        return new BloqueoAgendaResource(app(GestionAgenda::class)->bloqueo($request->all()));
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, BloqueoAgenda $bloqueoAgenda): BloqueoAgendaResource
    {
        return new BloqueoAgendaResource(app(GestionAgenda::class)->bloqueo(array_merge($bloqueoAgenda->toArray(), $request->all()), $bloqueoAgenda));
    }

    /**
     * Elimina un registro.
     */
    public function destroy(BloqueoAgenda $bloqueoAgenda): JsonResponse
    {
        app(GestionAgenda::class)->eliminarBloqueo($bloqueoAgenda);

        return response()->json(['message' => 'Bloqueo retirado']);
    }
}
