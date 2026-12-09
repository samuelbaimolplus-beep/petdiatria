<?php

namespace App\Modulos\ServiciosEspeciales\Services;

use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\AgendaAtencion\Services\DuracionCita;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ServiciosEspeciales\Models\Suscripcion;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class RecuperarSesion
{
    public function limite(object $sesion, Suscripcion $suscripcion): ?string
    {
        if ($sesion->responsabilidad !== 'PROPIETARIO') {
            return null;
        }
        $siguiente = DB::table('sesiones_suscripcion')->where('id_suscripcion', $suscripcion->getKey())
            ->where('numero_sesion', '>', $sesion->numero_sesion)->orderBy('numero_sesion')->value('fecha_programada_original');

        return $siguiente ? Carbon::parse($siguiente, AgendaCitas::ZONA)->subDay()->toDateString() : $suscripcion->fecha_fin;
    }

    public function programar(Suscripcion $suscripcion, int $idSesion, ?int $profesionalId, string $fecha): void
    {
        DB::transaction(function () use ($suscripcion, $idSesion, $profesionalId, $fecha) {
            $suscripcion = Suscripcion::whereKey($suscripcion->getKey())->lockForUpdate()->firstOrFail();
            $paciente = Paciente::whereKey($suscripcion->id_paciente)->lockForUpdate()->firstOrFail();
            $consulta = DB::table('sesiones_suscripcion')->where('id_suscripcion', $suscripcion->getKey())->where('id_sesion', $idSesion);
            $anterior = Cita::whereKey((clone $consulta)->value('id_cita'))->lockForUpdate()->first();
            $sesion = (clone $consulta)->lockForUpdate()->first();
            abort_unless($sesion, 404);
            $inicio = Carbon::createFromFormat('Y-m-d\TH:i', $fecha, AgendaCitas::ZONA)->setSecond(0);
            $limite = $this->limite($sesion, $suscripcion);

            if (! $suscripcion->fecha_pago || $sesion->estado !== 'PENDIENTE_REPROGRAMACION'
                || ! in_array($anterior?->estado, ['INASISTENCIA', 'NO_ASISTIO', 'CANCELADA'], true)
                || ! in_array($sesion->responsabilidad, ['PROPIETARIO', 'VETERINARIA'], true)
                || $sesion->id_atencion || ($limite && $inicio->toDateString() > $limite)) {
                throw ValidationException::withMessages(['inicio' => 'La sesión no tiene derecho de recuperación para el horario indicado.']);
            }
            $minutos = app(DuracionCita::class)->calcular($paciente->getKey(), [$sesion->id_servicio])[$sesion->id_servicio];
            $fin = $inicio->copy()->addMinutes($minutos);
            $profesionalId = app(AgendaSesionesSuscripcion::class)->seleccionar($paciente->getKey(), $sesion->id_servicio,
                $inicio, $fin, $sesion->numero_sesion, $profesionalId, limite: $limite)->getKey();
            $cita = app(AgendaCitas::class)->reservar($profesionalId, $inicio, $fin, null, function () use ($paciente, $profesionalId, $inicio, $fin, $sesion) {
                ProponerSuscripcion::validarProfesional(Profesional::findOrFail($profesionalId), $sesion->id_servicio);
                $cita = Cita::create([
                    'id_paciente' => $paciente->getKey(), 'id_profesional' => $profesionalId,
                    'fecha_hora_inicio' => $inicio, 'fecha_hora_fin' => $fin, 'estado' => 'CONFIRMADA', 'origen' => 'PRESENCIAL',
                ]);
                $cita->servicios()->attach($sesion->id_servicio, ['costo_estimado' => 0]);

                return $cita;
            }, pacienteId: $paciente->getKey());

            $consulta->update(['id_cita' => $cita->getKey(), 'estado' => 'PROGRAMADA']);
            if (in_array($suscripcion->estado, ['VENCIDA', 'COMPLETADA'], true)) {
                abort_unless($sesion->responsabilidad === 'VETERINARIA', 422, 'El período cerró.');
                $suscripcion->update(['estado' => 'RECUPERACION']);
            }
            AuditService::log('PROGRAMAR_RECUPERACION', 'SUSCRIPCIONES', [
                'sesion' => $idSesion, 'cita_anterior' => $anterior->getKey(), 'cita_recuperacion' => $cita->getKey(),
            ], $suscripcion);
        }, 3);
    }
}
