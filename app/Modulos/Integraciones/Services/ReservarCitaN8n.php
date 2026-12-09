<?php

namespace App\Modulos\Integraciones\Services;

use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\AgendaAtencion\Services\DuracionCita;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\Integraciones\Models\SolicitudCitaN8n;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class ReservarCitaN8n
{
    public function __construct(private AgendaCitas $agenda, private DuracionCita $duracion, private EventosCitaN8n $eventos) {}

    public function resumir(Propietario $propietario, array $datos, ?int $idCita): array
    {
        $mascota = $propietario->pacientes()->where('estado', 'ACTIVO')->findOrFail($datos['id_paciente']);
        $servicio = Servicio::where('estado', 'ACTIVO')->findOrFail($datos['id_servicio']);
        $this->citaOriginal($mascota->getKey(), $servicio->getKey(), $idCita);
        $inicio = Carbon::createFromFormat('Y-m-d H:i', $datos['inicio'], FechaAgendaN8n::ZONA)->startOfMinute();
        $this->agenda->validarAnticipacion($inicio);
        abort_if($servicio->modalidad_reserva_n8n === 'PRESENCIAL', 409, 'Este servicio se agenda en recepción.');

        $minutos = $this->duracion->calcular($mascota->getKey(), [$servicio->getKey()], usarDeclarados: true)[$servicio->getKey()];
        $fin = $inicio->copy()->addMinutes($minutos);
        abort_unless($this->agenda->pacienteDisponible($mascota->getKey(), $inicio, $fin, $idCita), 409,
            'La mascota ya tiene otra cita durante este intervalo.');
        $profesional = $this->profesionales($servicio)
            ->when(isset($datos['id_profesional']), fn ($query) => $query->whereKey($datos['id_profesional']))
            ->with('persona')->orderBy('id_persona')->get()
            ->first(fn (Profesional $candidato) => $this->agenda->disponible($candidato, $inicio, $fin, $idCita));
        abort_if($profesional === null, 409, 'Ese horario ya no está disponible. Elige otro.');

        return [
            'mascota' => $mascota->nombre,
            'servicio' => $servicio->nombre,
            'id_profesional' => $profesional->getKey(),
            'profesional' => trim($profesional->persona?->nombre.' '.$profesional->persona?->apellido1),
            'inicio' => $inicio->format('Y-m-d H:i'),
            'fin' => $fin->toDateTimeString(),
            'duracion_minutos' => $minutos,
            'precio_estimado' => $servicio->tarifasEspecie->firstWhere('id_especie', $mascota->id_especie)?->precio ?? $servicio->precio_base,
            'modalidad' => $servicio->modalidad_reserva_n8n,
        ];
    }

    public function citaOriginal(int $mascota, int $servicio, ?int $idCita): ?Cita
    {
        if ($idCita === null) {
            return null;
        }

        $cita = Cita::where('id_paciente', $mascota)->findOrFail($idCita);
        $this->validarCitaOriginal($cita, $servicio);

        return $cita;
    }

    public function solicitar(Propietario $propietario, array $datos, ?int $idCita = null, bool $desdeRecepcion = false): SolicitudCitaN8n
    {
        return DB::transaction(function () use ($propietario, $datos, $idCita, $desdeRecepcion): SolicitudCitaN8n {
            Propietario::whereKey($propietario->getKey())->lockForUpdate()->firstOrFail();
            $previa = SolicitudCitaN8n::where('id_propietario', $propietario->getKey())
                ->where('clave', $datos['clave'])->lockForUpdate()->first();
            $inicio = Carbon::createFromFormat('Y-m-d H:i', $datos['inicio'], FechaAgendaN8n::ZONA)->startOfMinute();

            if ($previa) {
                abort_unless($previa->id_cita_original === $idCita
                    && $previa->id_paciente === (int) $datos['id_paciente']
                    && $previa->id_servicio === (int) $datos['id_servicio']
                    && $previa->id_profesional === (int) $datos['id_profesional']
                    && $previa->inicio->equalTo($inicio), 409, 'La clave ya corresponde a otra solicitud.');

                if ($previa->estado === 'PENDIENTE') {
                    $this->agenda->validarAnticipacion($inicio);
                }

                return $previa;
            }

            $this->agenda->validarAnticipacion($inicio);
            $mascota = $propietario->pacientes()->where('estado', 'ACTIVO')->lockForUpdate()->findOrFail($datos['id_paciente']);
            $servicio = Servicio::where('estado', 'ACTIVO')->findOrFail($datos['id_servicio']);
            $cita = $this->citaOriginal($mascota->getKey(), $servicio->getKey(), $idCita);
            $solicitud = new SolicitudCitaN8n([
                'id_propietario' => $propietario->getKey(),
                'id_paciente' => $mascota->getKey(),
                'id_servicio' => $servicio->getKey(),
                'id_profesional' => $datos['id_profesional'],
                'id_cita_original' => $idCita,
                'inicio_original' => $cita?->fecha_hora_inicio,
                'inicio' => $inicio,
                'clave' => $datos['clave'],
                'estado' => 'PENDIENTE',
            ]);
            if (isset($datos['modalidad_esperada'])) {
                abort_unless($servicio->modalidad_reserva_n8n === $datos['modalidad_esperada']
                    && $servicio->precioParaEspecie($mascota->id_especie) === $datos['precio_esperado'], 409,
                    'La modalidad o el precio cambió. Consulta nuevamente la disponibilidad.');
            }
            $fin = $this->validarHorario($solicitud, $servicio, $desdeRecepcion);
            if (isset($datos['duracion_esperada']) && (int) $datos['duracion_esperada'] !== (int) $inicio->diffInMinutes($fin)) {
                abort(409, 'La duración cambió. Consulta los horarios disponibles antes de confirmar.');
            }
            $this->agenda->reservar($solicitud->id_profesional, $inicio, $fin, $idCita, fn () => $solicitud->save(), pacienteId: $mascota->getKey());

            if ($servicio->modalidad_reserva_n8n === 'AUTOMATICA' || ($desdeRecepcion && $servicio->modalidad_reserva_n8n === 'PRESENCIAL')) {
                return $this->confirmar($solicitud, porRecepcion: $desdeRecepcion, presencial: $desdeRecepcion);
            }

            $this->eventos->solicitud($solicitud, 'RECIBIDA');

            return $solicitud;
        }, 3);
    }

    public function aprobar(int $id): SolicitudCitaN8n
    {
        try {
            return DB::transaction(function () use ($id): SolicitudCitaN8n {
                $solicitud = SolicitudCitaN8n::whereKey($id)->lockForUpdate()->firstOrFail();

                return $solicitud->estado === 'CONFIRMADA' ? $solicitud : $this->confirmar($solicitud, porRecepcion: true);
            }, 3);
        } catch (HorarioNoDisponibleN8n|ValidationException $error) {
            if ($error instanceof HorarioNoDisponibleN8n || isset($error->errors()['fecha_hora'])) {
                $this->pedirOtroHorario($id);
            }

            throw $error;
        }
    }

    public function rechazar(int $id): void
    {
        DB::transaction(function () use ($id): void {
            $solicitud = SolicitudCitaN8n::whereKey($id)->lockForUpdate()->firstOrFail();
            if ($solicitud->estado === 'RECHAZADA') {
                return;
            }

            abort_unless($solicitud->estado === 'PENDIENTE', 409, 'La solicitud ya no está pendiente.');
            $solicitud->update(['estado' => 'RECHAZADA']);
            $this->eventos->solicitud($solicitud, 'RECHAZADA');
        }, 3);
    }

    public function pedirOtroHorario(int $id): bool
    {
        return DB::transaction(function () use ($id): bool {
            $solicitud = SolicitudCitaN8n::whereKey($id)->lockForUpdate()->firstOrFail();

            return $solicitud->estado === 'PENDIENTE' && $this->eventos->solicitud($solicitud, 'OTRO_HORARIO');
        }, 3);
    }

    private function confirmar(SolicitudCitaN8n $solicitud, bool $porRecepcion = false, bool $presencial = false): SolicitudCitaN8n
    {
        abort_unless($solicitud->estado === 'PENDIENTE', 409, 'La solicitud ya no está pendiente.');
        $mascota = $solicitud->mascota()->lockForUpdate()->firstOrFail();
        abort_unless($mascota->id_propietario === $solicitud->id_propietario && $mascota->estado === 'ACTIVO', 409, 'La mascota ya no está habilitada.');
        $servicio = $solicitud->servicio()->where('estado', 'ACTIVO')->firstOrFail();
        $fin = $this->validarHorario($solicitud, $servicio, $presencial);

        return $this->agenda->reservar($solicitud->id_profesional, $solicitud->inicio, $fin, $solicitud->id_cita_original, function () use ($solicitud, $servicio, $fin, $mascota, $porRecepcion, $presencial): SolicitudCitaN8n {
            // AgendaCitas mantiene bloqueado al profesional durante la confirmación.
            $profesional = Profesional::findOrFail($solicitud->id_profesional);
            abort_unless($profesional->estado === 'ACTIVO' && $profesional->servicios()->whereKey($servicio->getKey())
                ->where('servicios.estado', 'ACTIVO')->when(! $presencial, fn ($q) => $q->where('servicios.modalidad_reserva_n8n', '!=', 'PRESENCIAL'))->exists(), 409, 'El servicio ya no está disponible para ese profesional.');

            $atributos = [
                'id_profesional' => $solicitud->id_profesional,
                'fecha_hora_inicio' => $solicitud->inicio,
                'fecha_hora_fin' => $fin,
                'estado' => 'CONFIRMADA',
            ];

            if ($solicitud->inicio_original) {
                $cita = Cita::where('id_paciente', $mascota->getKey())->lockForUpdate()->findOrFail($solicitud->id_cita_original);
                $this->validarCitaOriginal($cita, $solicitud->id_servicio);
                abort_unless($cita->fecha_hora_inicio->equalTo($solicitud->inicio_original), 409, 'La cita cambió desde la solicitud.');
                $cita->update($atributos);
            } else {
                $cita = Cita::create($atributos + ['id_paciente' => $mascota->getKey(), 'origen' => $presencial ? 'PRESENCIAL' : 'WEB']);
            }

            $cita->detalleCitas()->updateOrCreate(['id_servicio' => $solicitud->id_servicio], [
                'costo_estimado' => $servicio->precioParaEspecie($mascota->id_especie),
                'tiempo_estimado_minutos' => (int) $solicitud->inicio->diffInMinutes($fin),
            ]);
            $solicitud->update(['estado' => 'CONFIRMADA', 'id_cita' => $cita->getKey()]);
            if ($solicitud->id_cita_original) {
                $this->eventos->cita($cita, 'REPROGRAMADA', $solicitud->getKey());
            } elseif ($porRecepcion) {
                $this->eventos->cita($cita, 'CONFIRMADA', $solicitud->getKey());
            }

            return $solicitud;
        }, pacienteId: $mascota->getKey());
    }

    private function validarHorario(SolicitudCitaN8n $solicitud, Servicio $servicio, bool $presencial = false): Carbon
    {
        $this->agenda->validarAnticipacion($solicitud->inicio);
        abort_if(! $presencial && $servicio->modalidad_reserva_n8n === 'PRESENCIAL', 409, 'Este servicio se agenda en recepción.');
        $profesional = $this->profesionales($servicio)->find($solicitud->id_profesional);
        if ($profesional === null) {
            throw new HorarioNoDisponibleN8n('Ese profesional ya no está disponible. Elige otro.');
        }
        $minutos = $this->duracion->calcular($solicitud->id_paciente, [$servicio->getKey()], usarDeclarados: true)[$servicio->getKey()];
        $fin = $solicitud->inicio->copy()->addMinutes($minutos);
        if (! $this->agenda->disponible($profesional, $solicitud->inicio, $fin, $solicitud->id_cita_original)) {
            throw new HorarioNoDisponibleN8n('Ese horario ya no está disponible. Elige otro.');
        }

        return $fin;
    }

    private function profesionales(Servicio $servicio): Builder
    {
        return Profesional::where('estado', 'ACTIVO')
            ->whereHas('servicios', fn ($query) => $query->whereKey($servicio->getKey()));
    }

    public function admiteCancelacion(Cita $cita): bool
    {
        return $cita->fecha_hora_inicio?->isFuture()
            && in_array($cita->estado, Cita::ESTADOS_PROGRAMADOS, true)
            && ! $cita->atenciones()->exists()
            && ! $cita->servicioDomicilio()->whereIn('estado', ['CANCELADO', 'COMPLETADO'])->exists()
            && $cita->sesionContratada() === null;
    }

    public function admiteReprogramacion(Cita $cita, int $servicio): bool
    {
        return $this->admiteCancelacion($cita)
            && ! $cita->servicioDomicilio()->exists()
            && $cita->detalleCitas()->count() === 1
            && $cita->detalleCitas()->where('id_servicio', $servicio)->exists();
    }

    private function validarCitaOriginal(Cita $cita, int $servicio): void
    {
        abort_unless($this->admiteReprogramacion($cita, $servicio), 409, 'Esta cita debe reprogramarse con recepción.');
    }
}
