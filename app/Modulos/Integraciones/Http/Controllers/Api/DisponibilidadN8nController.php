<?php

namespace App\Modulos\Integraciones\Http\Controllers\Api;

use App\Modulos\AgendaAtencion\Services\ConsultarDisponibilidad;
use App\Modulos\AgendaAtencion\Services\DuracionCita;
use App\Modulos\AgendaAtencion\Services\DuracionNoDeterminada;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\Integraciones\Services\FechaAgendaN8n;
use App\Modulos\Integraciones\Services\ReservarCitaN8n;
use App\Modulos\Integraciones\Services\SolicitarRevisionDuracion;
use App\Modulos\ServiciosEspeciales\Models\Vehiculo;
use App\Modulos\ServiciosEspeciales\Services\PlanificarDomicilio;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Carbon;
use Illuminate\Validation\Rule;

class DisponibilidadN8nController
{
    public function __invoke(Request $request, DuracionCita $duracionCita, ConsultarDisponibilidad $agenda, SolicitarRevisionDuracion $revision, FechaAgendaN8n $fechas, ReservarCitaN8n $reservar): JsonResponse
    {
        $domicilio = $request->filled('id_vehiculo');
        $servicioActivo = Rule::exists('servicios', 'id_servicio')->where('estado', 'ACTIVO');
        if ($domicilio) {
            $servicioActivo->where('disponible_domicilio', true);
        }

        $datos = $request->validate([
            'fecha' => ['required', 'date_format:Y-m-d'],
            'id_paciente' => ['required', 'integer', 'min:1'],
            'servicios' => ['required', 'array', 'list', 'min:1', 'max:10'],
            'servicios.*' => ['required', 'integer', 'min:1', 'distinct', $servicioActivo],
            'id_profesional' => ['sometimes', 'required', 'integer', 'min:1'],
            'id_cita' => ['sometimes', 'required', 'integer', 'min:1'],
            'id_vehiculo' => ['sometimes', 'required', 'integer', 'min:1'],
            'duracion_minutos' => ['prohibited'],
        ]);

        $fecha = $fechas->interpretar($datos['fecha'])->toDateString();

        /** @var Propietario $propietario */
        $propietario = $request->attributes->get('propietario_n8n');
        $mascota = $propietario->pacientes()->where('estado', 'ACTIVO')->find($datos['id_paciente']);
        if ($mascota === null) {
            return response()->json(['message' => 'Mascota no encontrada.'], 404);
        }

        $idCita = isset($datos['id_cita']) ? (int) $datos['id_cita'] : null;
        if ($idCita !== null) {
            abort_unless(count($datos['servicios']) === 1 && ! $domicilio, 422);
            $reservar->citaOriginal($mascota->getKey(), (int) $datos['servicios'][0], $idCita);
        }

        $unidad = $domicilio ? Vehiculo::where('estado', 'DISPONIBLE')->find($datos['id_vehiculo']) : null;
        if ($domicilio && $unidad === null) {
            return response()->json(['message' => 'La unidad móvil no está disponible.'], 422);
        }

        try {
            $duracion = array_sum($duracionCita->calcular($mascota->getKey(), $datos['servicios'], usarDeclarados: true));
        } catch (DuracionNoDeterminada $exception) {
            if (! $mascota->pendiente_validacion && $mascota->id_raza !== null) {
                throw $exception;
            }

            $contactos = $revision->registrar($mascota, $datos['servicios'], $datos['fecha'], $request->header('X-Petdiatria-Canal'));

            return response()->json([
                'estado' => 'REVISION_RECEPCION',
                'id_contactos' => $contactos,
                'message' => 'Recepción revisará los datos y coordinará la cita. Todavía no hay un horario reservado.',
            ], 202);
        }
        if ($domicilio && PlanificarDomicilio::operativa()) {
            $planificador = app(PlanificarDomicilio::class);
            $equipos = $planificador->opciones($planificador->fecha($fecha), $duracion, $datos['servicios'], $mascota->getKey())
                ->filter(fn ($opcion) => $opcion['unidad'] === $unidad->placa)->values();

            return response()->json([
                'estado' => $equipos->isEmpty() ? 'SIN_DISPONIBILIDAD' : 'DISPONIBLE',
                'fecha' => $datos['fecha'], 'duracion_minutos' => $duracion, 'equipos' => $equipos, 'profesionales' => [],
            ]);
        }

        $profesionales = $agenda->consultar(
            Carbon::parse($fecha, FechaAgendaN8n::ZONA),
            $duracion,
            $datos['id_profesional'] ?? null,
            $datos['servicios'],
            $unidad,
            $idCita,
            $mascota->getKey(),
        );

        $agendaProfesionales = collect($profesionales);
        if (! $agendaProfesionales->contains('tiene_horarios', true)) {
            return response()->json([
                'estado' => 'AGENDA_SIN_CONFIGURAR',
                'message' => 'Recepción debe revisar la configuración de la agenda para este servicio.',
            ], 422);
        }

        return response()->json([
            'estado' => $agendaProfesionales->contains(fn (array $profesional) => $profesional['slots'] !== [])
                ? 'DISPONIBLE' : 'SIN_DISPONIBILIDAD',
            'fecha' => $datos['fecha'],
            'duracion_minutos' => $duracion,
            'profesionales' => $profesionales,
        ]);
    }
}
