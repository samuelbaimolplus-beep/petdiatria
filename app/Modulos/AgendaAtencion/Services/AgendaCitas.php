<?php

namespace App\Modulos\AgendaAtencion\Services;

use App\Modulos\AgendaAtencion\Models\BloqueoAgenda;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use App\Modulos\ServiciosEspeciales\Models\Vehiculo;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AgendaCitas
{
    public function reservar(?int $profesionalId, Carbon $inicio, Carbon $fin, ?int $excluir, callable $guardar, ?int $vehiculoId = null): mixed
    {
        return DB::transaction(function () use ($profesionalId, $inicio, $fin, $excluir, $guardar, $vehiculoId) {
            $profesional = $profesionalId === null ? null : Profesional::whereKey($profesionalId)->lockForUpdate()->firstOrFail();
            if ($profesional && ! $this->disponible($profesional, $inicio, $fin, $excluir)) {
                throw ValidationException::withMessages(['fecha_hora' => 'El intervalo no está disponible: revise el turno, las citas y los bloqueos del profesional.']);
            }

            $unidadId = $vehiculoId ?? ($excluir ? ServicioDomicilio::where('id_cita', $excluir)->first()?->id_vehiculo : null);
            if ($unidadId) {
                $unidad = Vehiculo::whereKey($unidadId)->lockForUpdate()->firstOrFail();
                if ($unidad->estado !== 'DISPONIBLE' || $this->ocupacionesUnidad($unidad->getKey(), $inicio, $fin, $excluir)->exists()) {
                    throw ValidationException::withMessages(['id_vehiculo' => 'La unidad móvil no está disponible durante todo el intervalo. Elija otra unidad u horario.']);
                }
            }

            return $guardar();
        });
    }

    public function ocupacionesUnidad(int $unidadId, Carbon $inicio, Carbon $fin, ?int $excluir = null): Builder
    {
        return Cita::query()
            ->whereHas('servicioDomicilio', fn ($q) => $q->where('id_vehiculo', $unidadId)->where(fn ($estado) => $estado->whereNull('estado')->orWhereIn('estado', ServicioDomicilio::ESTADOS_ACTIVOS)))
            ->whereNotIn('estado', ['CANCELADA', 'INASISTENCIA', 'NO_ASISTIO'])
            ->when($excluir !== null, fn ($q) => $q->where('id_cita', '!=', $excluir))
            ->where('fecha_hora_inicio', '<', $fin)
            ->where('fecha_hora_fin', '>', $inicio);
    }

    public function disponible(Profesional $profesional, Carbon $inicio, Carbon $fin, ?int $excluir = null): bool
    {
        if ($profesional->estado === 'INACTIVO' || $fin->lessThanOrEqualTo($inicio)) {
            return false;
        }

        // Se admite un turno nocturno configurado que empieza el día anterior.
        $dentroDeTurno = false;
        foreach ([$inicio->copy()->subDay()->startOfDay(), $inicio->copy()->startOfDay()] as $dia) {
            foreach (($profesional->relationLoaded('horarios') ? $profesional->horarios->where('dia_semana', $dia->dayOfWeekIso) : $profesional->horarios()->where('dia_semana', $dia->dayOfWeekIso)->get()) as $turno) {
                if (! in_array(strtoupper((string) ($turno->estado ?? 'ACTIVO')), ['ACTIVO', '1', 'TRUE'], true)) {
                    continue;
                }
                $desde = Carbon::parse($dia->toDateString().' '.$turno->hora_inicio);
                $hasta = Carbon::parse($dia->toDateString().' '.$turno->hora_fin);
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

        if ($profesional->relationLoaded('citas') && $profesional->relationLoaded('bloqueosAgenda')) {
            $ocupado = $profesional->citas->contains(fn ($c) => $c->id_cita !== $excluir && ! in_array($c->estado, ['CANCELADA', 'INASISTENCIA', 'NO_ASISTIO'], true) && $c->fecha_hora_inicio < $fin && $c->fecha_hora_fin > $inicio);
            $bloqueado = $profesional->bloqueosAgenda->contains(fn ($b) => $b->fecha_hora_inicio < $fin && $b->fecha_hora_fin > $inicio);

            return ! $ocupado && ! $bloqueado;
        }
        $citas = Cita::where('id_profesional', $profesional->getKey())
            ->where(fn ($q) => $q->whereNull('estado')->orWhereNotIn('estado', ['CANCELADA', 'INASISTENCIA', 'NO_ASISTIO']))
            ->where('fecha_hora_inicio', '<', $fin)->where('fecha_hora_fin', '>', $inicio);
        if ($excluir !== null) {
            $citas->where('id_cita', '!=', $excluir);
        }

        return ! $citas->exists() && ! BloqueoAgenda::where('id_profesional', $profesional->getKey())
            ->where('fecha_hora_inicio', '<', $fin)->where('fecha_hora_fin', '>', $inicio)->exists();
    }
}
