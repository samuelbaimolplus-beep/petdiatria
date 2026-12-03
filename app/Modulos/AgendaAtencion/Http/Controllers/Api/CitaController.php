<?php

namespace App\Modulos\AgendaAtencion\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\AgendaAtencion\Http\Resources\CitaResource;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\AgendaAtencion\Services\CancelarCita;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\AnonymousResourceCollection;
use Illuminate\Validation\ValidationException;

class CitaController extends Controller
{
    /**
     * Lista de citas con paciente, profesional y servicios.
     */
    public function index(): AnonymousResourceCollection
    {
        $citas = Cita::with('paciente', 'profesional.persona', 'detalleCitas.servicio')
            ->orderBy('fecha_hora_inicio', 'desc')
            ->paginate(15);

        return CitaResource::collection($citas);
    }

    /**
     * Detalle de una cita con sus atenciones asociadas.
     */
    public function show(Cita $cita): CitaResource
    {
        $cita->load([
            'paciente',
            'profesional.persona',
            'detalleCitas.servicio',
            'servicioDomicilio',
            'atenciones.atencionVeterinaria',
            'atenciones.atencionEstetica',
        ]);

        return new CitaResource($cita);
    }

    /**
     * Programa una nueva cita.
     */
    public function store(Request $request): CitaResource
    {
        $validated = $request->validate([
            'id_paciente' => ['required', 'integer', 'exists:pacientes,id_paciente'],
            'id_profesional' => ['required', 'integer', 'exists:profesionales,id_persona'],
            'fecha_hora_inicio' => ['required', 'date'],
            'fecha_hora_fin' => ['required', 'date', 'after:fecha_hora_inicio'],
            'estado' => ['nullable', 'in:PROGRAMADA,CONFIRMADA,COMPLETADA'],
            'origen' => ['nullable', 'in:RECEPCION,WEB'],
        ]);

        $validated['estado'] = $validated['estado'] ?? 'PROGRAMADA';
        $cita = app(AgendaCitas::class)->reservar((int) $validated['id_profesional'], Carbon::parse($validated['fecha_hora_inicio']), Carbon::parse($validated['fecha_hora_fin']), null, fn () => Cita::create($validated));
        $cita->load('paciente', 'profesional.persona');

        return new CitaResource($cita);
    }

    /**
     * Actualiza una cita existente.
     */
    public function update(Request $request, Cita $cita): CitaResource
    {
        if ($cita->servicioDomicilio()->exists()) {
            throw ValidationException::withMessages(['estado' => 'Gestione esta solicitud desde estética móvil a domicilio.']);
        }
        $validated = $request->validate([
            'id_paciente' => ['sometimes', 'integer', 'exists:pacientes,id_paciente'],
            'id_profesional' => ['sometimes', 'integer', 'exists:profesionales,id_persona'],
            'fecha_hora_inicio' => ['sometimes', 'date'],
            'fecha_hora_fin' => ['sometimes', 'date'],
            'estado' => ['sometimes', 'in:PROGRAMADA,CONFIRMADA,COMPLETADA'],
            'origen' => ['sometimes', 'in:RECEPCION,WEB'],
        ]);

        $inicio = Carbon::parse($validated['fecha_hora_inicio'] ?? $cita->fecha_hora_inicio);
        $fin = Carbon::parse($validated['fecha_hora_fin'] ?? $cita->fecha_hora_fin);
        app(AgendaCitas::class)->reservar((int) ($validated['id_profesional'] ?? $cita->id_profesional), $inicio, $fin, (int) $cita->id_cita, fn () => $cita->update($validated));
        $cita->load('paciente', 'profesional.persona');

        return new CitaResource($cita);
    }

    /**
     * Cancela una cita conservando su historial.
     */
    public function destroy(Request $request, Cita $cita, CancelarCita $cancelar): JsonResponse
    {
        $validated = $request->validate(['motivo_cancelacion' => ['required', 'string', 'max:255']]);
        $cambiada = $cancelar->ejecutar($cita, $validated['motivo_cancelacion']);

        return response()->json(['message' => $cambiada ? 'Cita cancelada' : 'La cita ya estaba cancelada', 'estado' => $cita->estado, 'motivo_cancelacion' => $cita->motivo_cancelacion]);
    }
}
