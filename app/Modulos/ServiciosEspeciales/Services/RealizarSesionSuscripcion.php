<?php

namespace App\Modulos\ServiciosEspeciales\Services;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\CajaPagos\Services\Moneda;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class RealizarSesionSuscripcion
{
    public function finalizar(?Cita $cita, Atencion $atencion, Usuario $usuario): void
    {
        if (! $cita || ! Schema::hasTable('sesiones_suscripcion')) {
            return;
        }
        $sesion = DB::table('sesiones_suscripcion')->where('id_cita', $cita->getKey())->lockForUpdate()->first();
        if (! $sesion || ($sesion->estado === 'REALIZADA' && (int) $sesion->id_atencion === (int) $atencion->getKey())) {
            return;
        }
        abort_unless(AccesoSuscripciones::registraEstetica($usuario)
            && ($usuario->hasRole('SUPER_ADMIN') || (int) $usuario->id_persona === (int) $cita->id_profesional), 403);

        $suscripcion = DB::table('suscripciones')->where('id_suscripcion', $sesion->id_suscripcion)->first();
        $lineas = $atencion->atencionServicios()->where('id_servicio', $sesion->id_servicio)->lockForUpdate()->get();
        $cubierta = $lineas->first(fn ($linea) => (int) $linea->cantidad === 1
            && Moneda::centavos($linea->precio_unitario) === 0 && Moneda::centavos($linea->descuento ?? 0) === 0);
        if (! $atencion->atencionEstetica()->exists() || ! $suscripcion?->fecha_pago || $sesion->id_atencion || ! $cubierta
            || (int) $suscripcion->id_paciente !== (int) $atencion->id_paciente
            || ! in_array($sesion->estado, ['PROGRAMADA', 'EN_ATENCION'], true)
            || $cita->fecha_hora_inicio->gt(now(AgendaCitas::ZONA))
            || ! in_array($suscripcion->estado, ['PROGRAMADA', 'ACTIVA', 'RECUPERACION'], true)
            || in_array($cita->estado, ['CANCELADA', 'INASISTENCIA', 'NO_ASISTIO'], true)) {
            throw ValidationException::withMessages(['servicios' => 'Registre un baño cubierto válido y pendiente antes de finalizar la sesión.']);
        }
        $cubierta->forceFill(['id_sesion_suscripcion' => $sesion->id_sesion])->save();
        DB::table('sesiones_suscripcion')->where('id_sesion', $sesion->id_sesion)
            ->update(['id_atencion' => $atencion->getKey(), 'estado' => 'REALIZADA']);

        $pendientes = DB::table('sesiones_suscripcion')->where('id_suscripcion', $sesion->id_suscripcion)
            ->whereNotIn('estado', ['REALIZADA', 'PERDIDA'])->exists();
        $cambio = $pendientes ? ['estado' => $suscripcion->estado === 'RECUPERACION' ? 'RECUPERACION' : 'ACTIVA']
            : ['estado' => 'COMPLETADA', 'fecha_finalizacion' => now(AgendaCitas::ZONA)];
        DB::table('suscripciones')->where('id_suscripcion', $sesion->id_suscripcion)->update($cambio);
    }
}
