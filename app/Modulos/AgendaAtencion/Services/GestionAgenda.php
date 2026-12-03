<?php

namespace App\Modulos\AgendaAtencion\Services;

use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AgendaAtencion\Models\BloqueoAgenda;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\ServiciosProfesionales\Models\HorarioProfesional;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Services\ValidarHorarioProfesional;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class GestionAgenda
{
    public function horario(array $datos, ?HorarioProfesional $actual = null, bool $eliminar = false): ?HorarioProfesional
    {
        return DB::transaction(function () use ($datos, $actual, $eliminar) {
            $profId = $actual?->id_profesional ?? $datos['id_profesional'];
            $profesional = Profesional::whereKey($profId)->lockForUpdate()->firstOrFail();
            if (isset($datos['id_profesional']) && (int) $datos['id_profesional'] !== (int) $profId) {
                throw ValidationException::withMessages(['id_profesional' => 'No se puede trasladar un turno a otro profesional.']);
            }
            if ($eliminar) {
                $actual->delete();
            } else {
                $validated = app(ValidarHorarioProfesional::class)->validar($datos, $actual);
                if ($actual) {
                    $actual->update($validated);
                } else {
                    $actual = HorarioProfesional::create($validated);
                }
            }
            foreach (Cita::where('id_profesional', $profId)->where('fecha_hora_fin', '>', now())
                ->where(fn ($q) => $q->whereNull('estado')->orWhereNotIn('estado', ['CANCELADA', 'INASISTENCIA', 'NO_ASISTIO']))->get() as $cita) {
                if (! app(AgendaCitas::class)->disponible($profesional, $cita->fecha_hora_inicio, $cita->fecha_hora_fin, $cita->id_cita)) {
                    throw ValidationException::withMessages(['hora_inicio' => "Debe reprogramar primero la cita #{$cita->id_cita}; quedaría fuera del horario disponible."]);
                }
            }
            AuditService::log($eliminar ? 'ELIMINAR_HORARIO' : 'GUARDAR_HORARIO', 'PROFESIONALES', ['datos' => $datos], $actual);

            return $eliminar ? null : $actual;
        });
    }

    public function bloqueo(array $datos, ?BloqueoAgenda $actual = null): BloqueoAgenda
    {
        $v = Validator::make($datos, [
            'id_profesional' => ['required', 'integer', Rule::exists('profesionales', 'id_persona')->where('estado', 'ACTIVO')],
            'fecha_hora_inicio' => ['required', 'date'], 'fecha_hora_fin' => ['required', 'date', 'after:fecha_hora_inicio'],
            'motivo' => ['required', 'string', 'max:255'],
        ])->validate();
        // datetime-local envía una T; normalizar antes de comparar y persistir.
        foreach (['fecha_hora_inicio', 'fecha_hora_fin'] as $campo) {
            $v[$campo] = Carbon::parse($v[$campo])->toDateTimeString();
        }

        return DB::transaction(function () use ($v, $actual) {
            $prof = Profesional::whereKey($v['id_profesional'])->lockForUpdate()->firstOrFail();
            if ($actual && (int) $actual->id_profesional !== (int) $prof->id_persona) {
                throw ValidationException::withMessages(['id_profesional' => 'No se puede trasladar el bloqueo a otro profesional.']);
            }
            if (! $prof->horarios()->where(fn ($q) => $q->whereNull('estado')->orWhereIn('estado', ['ACTIVO', '1', 'TRUE']))->exists()) {
                throw ValidationException::withMessages(['id_profesional' => 'El profesional debe tener un horario activo configurado.']);
            }
            $cruces = BloqueoAgenda::where('id_profesional', $prof->id_persona)->where('fecha_hora_inicio', '<', $v['fecha_hora_fin'])->where('fecha_hora_fin', '>', $v['fecha_hora_inicio']);
            if ($actual) {
                $cruces->where('id_bloqueo', '!=', $actual->id_bloqueo);
            }
            if ($cruces->exists()) {
                throw ValidationException::withMessages(['fecha_hora_inicio' => 'El período se superpone con otro bloqueo.']);
            }
            $cita = Cita::where('id_profesional', $prof->id_persona)->where('fecha_hora_fin', '>', now())
                ->where(fn ($q) => $q->whereNull('estado')->orWhereNotIn('estado', ['CANCELADA', 'INASISTENCIA', 'NO_ASISTIO']))
                ->where('fecha_hora_inicio', '<', $v['fecha_hora_fin'])->where('fecha_hora_fin', '>', $v['fecha_hora_inicio'])->first();
            if ($cita) {
                throw ValidationException::withMessages(['fecha_hora_inicio' => "Debe reprogramar primero la cita #{$cita->id_cita}."]);
            }
            $antes = $actual?->toArray();
            if ($actual) {
                $actual->update($v);
            } else {
                $actual = BloqueoAgenda::create($v);
            }
            AuditService::log('GUARDAR_BLOQUEO_AGENDA', 'AGENDA', ['antes' => $antes, 'despues' => $v], $actual);

            return $actual;
        });
    }

    public function eliminarBloqueo(BloqueoAgenda $bloqueo): void
    {
        DB::transaction(function () use ($bloqueo) {
            Profesional::whereKey($bloqueo->id_profesional)->lockForUpdate()->firstOrFail();
            AuditService::log('ELIMINAR_BLOQUEO_AGENDA', 'AGENDA', $bloqueo->toArray(), $bloqueo);
            $bloqueo->delete();
        });
    }
}
