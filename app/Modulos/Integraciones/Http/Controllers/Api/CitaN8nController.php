<?php

namespace App\Modulos\Integraciones\Http\Controllers\Api;

use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\AgendaAtencion\Services\CancelarCita;
use App\Modulos\AgendaAtencion\Services\DuracionNoDeterminada;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\Integraciones\Models\SolicitudCitaN8n;
use App\Modulos\Integraciones\Services\EventosCitaN8n;
use App\Modulos\Integraciones\Services\ReservarCitaN8n;
use App\Modulos\Integraciones\Services\SolicitarRevisionDuracion;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\DB;

class CitaN8nController
{
    public function index(Request $request): JsonResponse
    {
        $propietario = $this->propietario($request);
        $ahora = now(AgendaCitas::ZONA);
        $citas = $this->citas($propietario)->with(['paciente:id_paciente,nombre', 'servicios:id_servicio,nombre'])
            ->where(fn (Builder $vigentes) => $vigentes->where('estado', 'EN_ATENCION')
                ->orWhere(fn (Builder $programadas) => $programadas->whereIn('estado', Cita::ESTADOS_PROGRAMADOS)
                    ->where(fn (Builder $horario) => $horario->where('fecha_hora_inicio', '>=', $ahora)
                        ->orWhere('fecha_hora_fin', '>', $ahora))))
            ->whereDoesntHave('servicioDomicilio', fn (Builder $visita) => $visita->whereIn('estado', ['CANCELADO', 'COMPLETADO']))
            ->orderBy('fecha_hora_inicio')->orderBy('id_cita')->limit(30)->get([
                'id_cita', 'id_paciente', 'id_profesional', 'fecha_hora_inicio', 'fecha_hora_fin', 'estado',
            ]);

        $solicitudes = SolicitudCitaN8n::where('id_propietario', $propietario->getKey())
            ->whereIn('id_paciente', $propietario->pacientes()->select('id_paciente'))
            ->where('estado', 'PENDIENTE')
            ->with(['mascota:id_paciente,nombre', 'servicio:id_servicio,nombre'])
            ->orderBy('inicio')->orderBy('id_solicitud')->limit(30)->get([
                'id_solicitud', 'id_paciente', 'id_servicio', 'id_cita_original', 'inicio', 'estado',
            ]);

        return response()->json(['citas' => $citas, 'solicitudes' => $solicitudes]);
    }

    public function show(Request $request, ReservarCitaN8n $reglas, int $id): JsonResponse
    {
        $cita = $this->citas($this->propietario($request))
            ->with(['paciente', 'detalleCitas.servicio', 'profesional.persona'])->findOrFail($id);
        $servicios = $cita->detalleCitas->map(fn ($detalle) => [
            'nombre' => $detalle->servicio?->nombre,
            'area' => $detalle->servicio?->categoria,
            'precio' => $detalle->costo_estimado,
        ]);
        $persona = $cita->profesional?->persona;
        $detalle = $cita->detalleCitas->count() === 1 ? $cita->detalleCitas->first() : null;
        $servicio = $detalle?->servicio;
        $reprogramable = $cita->paciente?->estado === 'ACTIVO' && $servicio?->estado === 'ACTIVO'
            && $servicio->modalidad_reserva_n8n !== 'PRESENCIAL'
            && $reglas->admiteReprogramacion($cita, $detalle->id_servicio);

        return response()->json([
            'mascota' => $cita->paciente?->nombre,
            'servicios' => $servicios,
            'inicio' => $cita->fecha_hora_inicio?->toDateTimeString(),
            'fin' => $cita->fecha_hora_fin?->toDateTimeString(),
            'duracion_minutos' => $cita->fecha_hora_inicio && $cita->fecha_hora_fin
                ? (int) $cita->fecha_hora_inicio->diffInMinutes($cita->fecha_hora_fin) : null,
            'profesional' => trim($persona?->nombre.' '.$persona?->apellido1),
            'modalidad' => $cita->servicioDomicilio()->exists() ? 'A domicilio' : 'En clínica',
            'estado' => $cita->estado,
            'precio_estimado' => $servicios->isNotEmpty() && ! $servicios->contains(fn ($servicio) => $servicio['precio'] === null) ? $servicios->sum('precio') : null,
            'id_paciente' => $cita->id_paciente,
            'id_servicio_reprogramable' => $reprogramable ? $detalle->id_servicio : null,
            'puede_cancelar' => $reglas->admiteCancelacion($cita),
        ]);
    }

    public function resumir(Request $request, ReservarCitaN8n $reservar): JsonResponse
    {
        $datos = $request->validate([
            'id_paciente' => ['required', 'integer', 'min:1'],
            'id_servicio' => ['required', 'integer', 'min:1'],
            'id_profesional' => ['sometimes', 'required', 'integer', 'min:1'],
            'id_cita' => ['sometimes', 'required', 'integer', 'min:1'],
            'inicio' => ['required', 'date_format:Y-m-d H:i'],
        ]);

        return response()->json($reservar->resumir(
            $this->propietario($request), $datos, isset($datos['id_cita']) ? (int) $datos['id_cita'] : null,
        ));
    }

    public function store(Request $request, ReservarCitaN8n $reservar, SolicitarRevisionDuracion $revision): JsonResponse
    {
        return $this->solicitar($request, $reservar, $revision);
    }

    public function reprogramar(Request $request, ReservarCitaN8n $reservar, SolicitarRevisionDuracion $revision, int $id): JsonResponse
    {
        return $this->solicitar($request, $reservar, $revision, $id);
    }

    public function cancelar(Request $request, CancelarCita $cancelar, ReservarCitaN8n $reglas, int $id): JsonResponse
    {
        $propietario = $this->propietario($request);
        $motivo = $request->validate(['motivo' => ['required', 'string', 'max:255']])['motivo'];
        $cita = DB::transaction(function () use ($propietario, $id, $motivo, $cancelar, $reglas): Cita {
            $cita = $this->citas($propietario)->lockForUpdate()->findOrFail($id);
            if ($cita->estado !== 'CANCELADA') {
                abort_unless($reglas->admiteCancelacion($cita), 409, 'Esta cita debe gestionarse con recepción.');
                $cancelar->ejecutar($cita, $motivo);
            }

            return $cita;
        }, 3);

        return response()->json(['id_cita' => $cita->getKey(), 'estado' => $cita->estado]);
    }

    public function retirar(Request $request, EventosCitaN8n $eventos, int $id): JsonResponse
    {
        $propietario = $this->propietario($request);
        $solicitud = DB::transaction(function () use ($propietario, $id, $eventos): SolicitudCitaN8n {
            $solicitud = SolicitudCitaN8n::where('id_propietario', $propietario->getKey())
                ->whereIn('id_paciente', $propietario->pacientes()->select('id_paciente'))->lockForUpdate()->findOrFail($id);
            abort_unless(in_array($solicitud->estado, ['PENDIENTE', 'CANCELADA'], true), 409, 'La solicitud ya se confirmó. Cancela la cita desde el menú.');
            if ($solicitud->estado !== 'CANCELADA') {
                $solicitud->update(['estado' => 'CANCELADA']);
                $eventos->solicitud($solicitud, 'CANCELADA');
            }

            return $solicitud;
        }, 3);

        return response()->json(['id_solicitud' => $solicitud->getKey(), 'estado' => $solicitud->estado]);
    }

    private function solicitar(Request $request, ReservarCitaN8n $reservar, SolicitarRevisionDuracion $revision, ?int $id = null): JsonResponse
    {
        $datos = $request->validate([
            'id_paciente' => ['required', 'integer', 'min:1'],
            'id_servicio' => ['required', 'integer', 'min:1'],
            'id_profesional' => ['required', 'integer', 'min:1'],
            'inicio' => ['required', 'date_format:Y-m-d H:i'],
            'clave' => ['required', 'string', 'max:100'],
            'duracion_esperada' => ['sometimes', 'required', 'integer', 'min:1'],
        ]);
        $propietario = $this->propietario($request);
        try {
            $solicitud = $reservar->solicitar($propietario, $datos, $id);
        } catch (DuracionNoDeterminada $exception) {
            $mascota = $propietario->pacientes()->where('estado', 'ACTIVO')->findOrFail($datos['id_paciente']);
            if (! $mascota->pendiente_validacion && $mascota->id_raza !== null) {
                throw $exception;
            }

            $contactos = $revision->registrar($mascota, [$datos['id_servicio']], substr($datos['inicio'], 0, 10), $request->header('X-Petdiatria-Canal'));

            return response()->json([
                'estado' => 'REVISION_RECEPCION',
                'id_contactos' => $contactos,
                'message' => $id === null
                    ? 'Recepción revisará los datos y coordinará la cita. Todavía no hay un horario reservado.'
                    : 'Recepción revisará la reprogramación. Tu cita actual permanece sin cambios.',
            ], 202);
        }

        return response()->json([
            'id_solicitud' => $solicitud->getKey(),
            'id_cita' => $solicitud->id_cita,
            'estado' => $solicitud->estado,
            'inicio' => $solicitud->inicio->toDateTimeString(),
            'fin' => $solicitud->cita?->fecha_hora_fin?->toDateTimeString(),
            'message' => $solicitud->estado === 'PENDIENTE'
                ? 'Tu solicitud quedó pendiente de revisión. El horario todavía no está reservado.'
                : ($solicitud->estado === 'CANCELADA' ? 'La solicitud está cancelada.' : 'La cita quedó confirmada.'),
        ], $solicitud->estado === 'PENDIENTE' ? 202 : 200);
    }

    private function propietario(Request $request): Propietario
    {
        return $request->attributes->get('propietario_n8n');
    }

    private function citas(Propietario $propietario): Builder
    {
        return Cita::whereIn('id_paciente', $propietario->pacientes()->select('id_paciente'));
    }
}
