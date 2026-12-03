<?php

namespace App\Modulos\AgendaAtencion\Services;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AdministracionSeguridad\Services\PermisosSistema;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class IniciarAtencionPendiente
{
    public function puede(Usuario $usuario, Atencion $atencion): bool
    {
        if (! $usuario->canAccessModule('atenciones', 'write')) {
            return false;
        }
        if ($atencion->atencionVeterinaria || $atencion->es_urgencia) {
            return $usuario->canWriteClinical();
        }
        if (! $atencion->atencionEstetica) {
            return false;
        }

        return $usuario->canWriteClinical() || $usuario->roles()
            ->where(fn ($q) => $q->whereNull('roles.estado')->orWhere('roles.estado', '!=', 'INACTIVO'))
            ->get()->contains(fn ($rol) => in_array(PermisosSistema::nombre($rol->nombre), ['SPA', 'ESTETICO'], true));
    }

    public function iniciar(int $id, int $idProfesional, Usuario $usuario): bool
    {
        return DB::transaction(function () use ($id, $idProfesional, $usuario) {
            // Mantener el orden de bloqueo usado al registrar o cancelar una visita.
            $idCita = Atencion::whereKey($id)->value('id_cita');
            $cita = $idCita ? Cita::whereKey($idCita)->lockForUpdate()->firstOrFail() : null;
            $domicilio = $cita?->servicioDomicilio()->lockForUpdate()->first();
            $atencion = Atencion::with(['atencionVeterinaria', 'atencionEstetica'])->whereKey($id)->lockForUpdate()->firstOrFail();
            abort_unless($this->puede($usuario, $atencion), 403, 'No tienes autorización para iniciar este tipo de atención.');
            if ($atencion->estado === 'EN_CURSO') {
                return false;
            }
            if ($atencion->estado !== 'PENDIENTE' || $atencion->fecha_hora_fin !== null) {
                throw ValidationException::withMessages(['iniciar_atencion' => 'Solo se puede iniciar una atención pendiente sin fecha de cierre.']);
            }
            if (($cita && in_array($cita->estado, ['CANCELADA', 'INASISTENCIA', 'NO_ASISTIO', 'COMPLETADA', 'ATENDIDA'], true))
                || ($domicilio && in_array($domicilio->estado, ['CANCELADO', 'COMPLETADO'], true))) {
                throw ValidationException::withMessages(['iniciar_atencion' => 'La cita asociada está cerrada o cancelada. Revisa sus datos antes de iniciar.']);
            }

            $profesional = Profesional::whereKey($idProfesional)->lockForUpdate()->first();
            if (! $profesional || $profesional->estado !== 'ACTIVO') {
                throw ValidationException::withMessages(['id_profesional_inicio' => 'Selecciona un profesional registrado y activo.']);
            }
            $principales = $atencion->participaciones()->where('rol_atencion', 'PRINCIPAL')->get();
            if ($principales->count() > 1 || ($principales->isNotEmpty() && (int) $principales->first()->id_profesional !== $idProfesional)) {
                throw ValidationException::withMessages(['id_profesional_inicio' => 'La atención ya tiene un responsable principal. Conserva esa asignación o solicita su revisión antes de iniciar.']);
            }

            $antes = ['estado' => $atencion->getRawOriginal('estado'), 'fecha_hora_inicio' => $atencion->fecha_hora_inicio];
            $participacion = $atencion->participaciones()->where('id_profesional', $idProfesional)->first();
            $rolAnterior = $participacion?->rol_atencion;
            if ($participacion) {
                $participacion->update(['rol_atencion' => 'PRINCIPAL']);
            } else {
                $atencion->participaciones()->create(['id_profesional' => $idProfesional, 'rol_atencion' => 'PRINCIPAL']);
            }

            $atencion->update(['estado' => 'EN_CURSO', 'fecha_hora_inicio' => now()]);
            $cita?->update(['estado' => 'EN_ATENCION']);
            $domicilio?->update(['estado' => 'EN_ATENCION']);
            AuditService::log('INICIAR_ATENCION', 'ATENCIONES', [
                'antes' => $antes,
                'despues' => ['estado' => $atencion->estado, 'fecha_hora_inicio' => $atencion->fecha_hora_inicio],
                'id_profesional' => $idProfesional,
                'rol_anterior' => $rolAnterior,
            ], $atencion, $usuario->id_usuario, 'EXITO', 'Atención pendiente iniciada con profesional responsable.');

            return true;
        });
    }
}
