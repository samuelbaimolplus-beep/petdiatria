<?php

namespace App\Modulos\AgendaAtencion\Services;

use App\Modulos\ServiciosEspeciales\Services\PlanificarDomicilio;
use App\Modulos\AgendaAtencion\Models\BloqueoAgenda;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use App\Modulos\ServiciosEspeciales\Models\Vehiculo;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Carbon\Carbon;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AgendaCitas
{
    public const ZONA = 'America/La_Paz';

    public const HORARIO_VENCIDO = 'No se puede confirmar esta cita porque el horario solicitado ya transcurrió. Selecciona un nuevo horario.';

    public function motivoHorarioNoReservable(CarbonInterface $inicio, ?CarbonInterface $ahora = null): ?string
    {
        $ahora ??= Carbon::now(self::ZONA);
        if ($inicio->lessThanOrEqualTo($ahora)) {
            return self::HORARIO_VENCIDO;
        }

        $minutos = (int) config('agenda.anticipacion_minutos');
        if ($minutos > 0 && $inicio->lessThan($ahora->copy()->addMinutes($minutos))) {
            return "El horario requiere al menos {$minutos} minutos de anticipación. Selecciona un nuevo horario.";
        }

        return null;
    }

    public function validarAnticipacion(CarbonInterface $inicio): void
    {
        if ($mensaje = $this->motivoHorarioNoReservable($inicio)) {
            throw ValidationException::withMessages(['fecha_hora' => $mensaje]);
        }
    }

    public function reservar(?int $profesionalId, Carbon $inicio, Carbon $fin, ?int $excluir, callable $guardar, ?int $vehiculoId = null, ?int $pacienteId = null, ?int $plan = null): mixed
    {
        $inicio = $inicio->copy()->setTimezone(self::ZONA);
        $fin = $fin->copy()->setTimezone(self::ZONA);

        return DB::transaction(function () use ($profesionalId, $inicio, $fin, $excluir, $guardar, $vehiculoId, $pacienteId, $plan) {
            if ($pacienteId !== null) {
                Paciente::whereKey($pacienteId)->lockForUpdate()->firstOrFail();
                if (! $this->pacienteDisponible($pacienteId, $inicio, $fin, $excluir)) {
                    throw ValidationException::withMessages(['fecha_hora' => 'La mascota ya tiene otra cita durante este intervalo.']);
                }
            }
            $profesional = $profesionalId === null ? null : Profesional::whereKey($profesionalId)->lockForUpdate()->firstOrFail();
            $this->validarAnticipacion($inicio);
            if ($profesional && ! $this->disponible($profesional, $inicio, $fin, $excluir, plan: $plan)) {
                throw ValidationException::withMessages(['fecha_hora' => 'El intervalo no está disponible: revise el turno, las citas y los bloqueos del profesional.']);
            }

            $unidadId = $vehiculoId ?? ($excluir ? ServicioDomicilio::where('id_cita', $excluir)->first()?->id_vehiculo : null);
            if ($unidadId) {
                $unidad = Vehiculo::whereKey($unidadId)->lockForUpdate()->firstOrFail();
                if ($unidad->estado !== 'DISPONIBLE' || $this->ocupacionesUnidad($unidad->getKey(), $inicio, $fin, $excluir)->exists()
                    || (PlanificarDomicilio::habilitado() && app(PlanificarDomicilio::class)->intervalo($inicio, $fin, $plan)->where('id_vehiculo', $unidadId)->exists())) {
                    throw ValidationException::withMessages(['id_vehiculo' => 'La unidad móvil no está disponible durante todo el intervalo. Elija otra unidad u horario.']);
                }
            }

            $this->validarAnticipacion($inicio);

            return $guardar();
        });
    }

    public function pacienteDisponible(int $paciente, Carbon $inicio, Carbon $fin, ?int $excluir = null): bool
    {
        return ! $this->ocupacionesPaciente($paciente, $inicio, $fin, $excluir)->exists();
    }

    public function ocupacionesPaciente(int $paciente, Carbon $inicio, Carbon $fin, ?int $excluir = null): Builder
    {
        return Cita::where('id_paciente', $paciente)
            ->when($excluir !== null, fn ($q) => $q->whereKeyNot($excluir))
            ->where(fn ($q) => $q->whereNull('estado')->orWhereNotIn('estado', ['CANCELADA', 'INASISTENCIA', 'NO_ASISTIO']))
            ->where('fecha_hora_inicio', '<', $fin)->where('fecha_hora_fin', '>', $inicio);
    }

    public function ocupacionesUnidad(int $unidadId, Carbon $inicio, Carbon $fin, ?int $excluir = null, ?int $plan = null): Builder
    {
        return Cita::query()
            ->whereHas('servicioDomicilio', fn ($q) => $q->where('id_vehiculo', $unidadId)->when($plan, fn ($d) => $d->where(fn ($r) => $r->whereNull('id_planificacion')->orWhere('id_planificacion', '!=', $plan)))->where(fn ($estado) => $estado->whereNull('estado')->orWhereIn('estado', ServicioDomicilio::ESTADOS_ACTIVOS)))
            ->whereNotIn('estado', ['CANCELADA', 'INASISTENCIA', 'NO_ASISTIO'])
            ->when($excluir !== null, fn ($q) => $q->where('id_cita', '!=', $excluir))
            ->where('fecha_hora_inicio', '<', $fin)
            ->where('fecha_hora_fin', '>', $inicio);
    }

    public function disponible(Profesional $profesional, Carbon $inicio, Carbon $fin, ?int $excluir = null, ?int $plan = null, bool $ignorarEquipos = false): bool
    {
        if ($profesional->estado === 'INACTIVO' || $fin->lessThanOrEqualTo($inicio)) {
            return false;
        }

        if (! $ignorarEquipos && PlanificarDomicilio::habilitado()
            && app(PlanificarDomicilio::class)->intervalo($inicio, $fin, $plan)
                ->whereHas('integrantes', fn ($p) => $p->whereKey($profesional->getKey()))->exists()) {
            return false;
        }

        // Se admite un turno nocturno configurado que empieza el día anterior.
        $dentroDeTurno = false;
        foreach ([$inicio->copy()->subDay()->startOfDay(), $inicio->copy()->startOfDay()] as $dia) {
            foreach (($profesional->relationLoaded('horarios') ? $profesional->horarios->where('dia_semana', $dia->dayOfWeekIso) : $profesional->horarios()->where('dia_semana', $dia->dayOfWeekIso)->get()) as $turno) {
                if (! in_array(strtoupper((string) ($turno->estado ?? 'ACTIVO')), ['ACTIVO', '1', 'TRUE'], true)) {
                    continue;
                }
                $desde = Carbon::parse($dia->toDateString().' '.$turno->hora_inicio, self::ZONA);
                $hasta = Carbon::parse($dia->toDateString().' '.$turno->hora_fin, self::ZONA);
                if ($hasta->lessThanOrEqualTo($desde)) {
                    $hasta->addDay();
                }
                if ($inicio->greaterThanOrEqualTo($desde) && $fin->lessThanOrEqualTo($hasta)) {
                    $dentroDeTurno = true;
                    break 2;
                }
            }
        }
        if (! $dentroDeTurno) {
            return false;
        }

        if (! $plan && $profesional->relationLoaded('citas') && $profesional->relationLoaded('bloqueosAgenda')) {
            $ocupado = $profesional->citas->contains(fn ($c) => $c->id_cita !== $excluir && ! in_array($c->estado, ['CANCELADA', 'INASISTENCIA', 'NO_ASISTIO'], true) && $c->fecha_hora_inicio < $fin && $c->fecha_hora_fin > $inicio);
            $bloqueado = $profesional->bloqueosAgenda->contains(fn ($b) => $b->fecha_hora_inicio < $fin && $b->fecha_hora_fin > $inicio);

            return ! $ocupado && ! $bloqueado;
        }
        $citas = Cita::where('id_profesional', $profesional->getKey())
            ->where(fn ($q) => $q->whereNull('estado')->orWhereNotIn('estado', ['CANCELADA', 'INASISTENCIA', 'NO_ASISTIO']))
            ->where('fecha_hora_inicio', '<', $fin)->where('fecha_hora_fin', '>', $inicio);
        if ($plan) {
            $citas->whereDoesntHave('servicioDomicilio', fn ($d) => $d->where('id_planificacion', $plan));
        }
        if ($excluir !== null) {
            $citas->where('id_cita', '!=', $excluir);
        }

        return ! $citas->exists() && ! BloqueoAgenda::where('id_profesional', $profesional->getKey())
            ->where('fecha_hora_inicio', '<', $fin)->where('fecha_hora_fin', '>', $inicio)->exists();
    }
}
