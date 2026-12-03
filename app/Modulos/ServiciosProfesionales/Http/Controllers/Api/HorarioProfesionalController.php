<?php

namespace App\Modulos\ServiciosProfesionales\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\AgendaAtencion\Services\GestionAgenda;
use App\Modulos\ServiciosProfesionales\Http\Resources\HorarioProfesionalResource;
use App\Modulos\ServiciosProfesionales\Models\HorarioProfesional;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;

class HorarioProfesionalController extends Controller
{
    /**
     * Lista de horario_profesionales con sus relaciones principales.
     */
    public function index(): AnonymousResourceCollection
    {
        $horarioProfesional = HorarioProfesional::with('profesional')
            ->orderByDesc('id_horario')
            ->paginate(15);

        return HorarioProfesionalResource::collection($horarioProfesional);
    }

    /**
     * Detalle de un registro.
     */
    public function show(HorarioProfesional $horarioProfesional): HorarioProfesionalResource
    {
        $horarioProfesional->load('profesional');

        return new HorarioProfesionalResource($horarioProfesional);
    }

    /**
     * Registra un nuevo registro.
     */
    public function store(Request $request): HorarioProfesionalResource
    {
        return new HorarioProfesionalResource(app(GestionAgenda::class)->horario($request->only(['id_profesional', 'dia_semana', 'hora_inicio', 'hora_fin', 'estado'])));
    }

    /**
     * Actualiza un registro existente.
     */
    public function update(Request $request, HorarioProfesional $horarioProfesional): HorarioProfesionalResource
    {
        $campos = ['id_profesional', 'dia_semana', 'hora_inicio', 'hora_fin', 'estado'];

        return new HorarioProfesionalResource(app(GestionAgenda::class)->horario(array_merge($horarioProfesional->only($campos), $request->only($campos)), $horarioProfesional));
    }

    /**
     * Elimina un registro.
     */
    public function destroy(HorarioProfesional $horarioProfesional): JsonResponse
    {
        app(GestionAgenda::class)->horario($horarioProfesional->toArray(), $horarioProfesional, true);

        return response()->json(['message' => 'Turno eliminado']);
    }
}
