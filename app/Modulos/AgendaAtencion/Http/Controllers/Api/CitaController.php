<?php

namespace App\Modulos\AgendaAtencion\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\AgendaAtencion\Http\Resources\CitaResource;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\AgendaAtencion\Services\CancelarCita;
use App\Modulos\Integraciones\Services\EventosCitaN8n;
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
        $inicio = Carbon::parse($validated['fecha_hora_inicio'], AgendaCitas::ZONA)->setTimezone(AgendaCitas::ZONA);
        $fin = Carbon::parse($validated['fecha_hora_fin'], AgendaCitas::ZONA)->setTimezone(AgendaCitas::ZONA);
        $validated['fecha_hora_inicio'] = $inicio;
        $validated['fecha_hora_fin'] = $fin;
        $cita = app(AgendaCitas::class)->reservar((int) $validated['id_profesional'], $inicio, $fin, null, function () use ($validated): Cita {
            $cita = Cita::create($validated);
            if ($cita->estado === 'CONFIRMADA') {
                app(EventosCitaN8n::class)->cita($cita, 'CONFIRMADA');
            }

            return $cita;
        }, pacienteId: (int) $validated['id_paciente']);
        $cita->load('paciente', 'profesional.persona');

        return new CitaResource($cita);
    }

    /**
     * Actualiza una cita existente.
     */
    public function update(Request $request, Cita $cita): CitaResource
    {
        if ($cita->sesionContratada()) {
            throw ValidationException::withMessages(['estado' => 'Gestione la agenda de esta sesión desde la cita o la suscripción en el panel.']);
        }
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

        $inicio = Carbon::parse($validated['fecha_hora_inicio'] ?? $cita->fecha_hora_inicio, AgendaCitas::ZONA)->setTimezone(AgendaCitas::ZONA);
        $fin = Carbon::parse($validated['fecha_hora_fin'] ?? $cita->fecha_hora_fin, AgendaCitas::ZONA)->setTimezone(AgendaCitas::ZONA);
        if (array_key_exists('fecha_hora_inicio', $validated)) {
            $validated['fecha_hora_inicio'] = $inicio;
        }
        if (array_key_exists('fecha_hora_fin', $validated)) {
            $validated['fecha_hora_fin'] = $fin;
        }
        $cambiaAgenda = array_intersect_key($validated, array_flip(['fecha_hora_inicio', 'fecha_hora_fin', 'id_profesional', 'id_paciente'])) !== [];
        if ($cambiaAgenda || (($validated['estado'] ?? null) === 'CONFIRMADA' && $cita->estado !== 'CONFIRMADA')) {
            app(AgendaCitas::class)->reservar((int) ($validated['id_profesional'] ?? $cita->id_profesional), $inicio, $fin, (int) $cita->id_cita, function () use ($cita, $validated): void {
                $actual = Cita::whereKey($cita->getKey())->lockForUpdate()->firstOrFail();
                $actual->update($validated);
                $eventos = app(EventosCitaN8n::class);
                if ($actual->wasChanged(['fecha_hora_inicio', 'fecha_hora_fin', 'id_profesional'])) {
                    $eventos->cita($actual, 'REPROGRAMADA');
                } elseif ($actual->wasChanged('estado') && $actual->estado === 'CONFIRMADA') {
                    $eventos->cita($actual, 'CONFIRMADA');
                }
                $cita->refresh();
            }, pacienteId: (int) ($validated['id_paciente'] ?? $cita->id_paciente));
        } else {
            $cita->update($validated);
        }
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
