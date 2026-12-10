<?php

namespace App\Modulos\ServiciosEspeciales\Services;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\ServiciosEspeciales\Models\PlanificacionDomicilio;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class EjecutarRecorrido
{
    public function autorizarEquipo(PlanificacionDomicilio $plan, Usuario $usuario): void
    {
        abort_unless($usuario->hasRole('TRANSPORTE') && $usuario->canAccessModule('servicio_domicilio', 'write')
            && $plan->integrantes()->whereKey($usuario->id_persona)->exists(), 403);
    }

    public function recorrido(PlanificacionDomicilio $plan, Usuario $usuario, string $accion): void
    {
        DB::transaction(function () use ($plan, $usuario, $accion) {
            $plan = PlanificacionDomicilio::whereKey($plan)->lockForUpdate()->firstOrFail();
            if ($accion === 'cancelar') {
                app(PlanificarDomicilio::class)->gestionar($usuario);
                $this->validar($plan->estado === 'PROGRAMADO' && ! $plan->visitas()->where('estado', '!=', 'CANCELADO')->exists(),
                    'Resuelve las visitas antes de cancelar el recorrido.');
                $plan->update(['estado' => 'CANCELADO']);
            } else {
                $this->autorizarEquipo($plan, $usuario);
                if ($accion === 'iniciar') {
                    $this->validar($plan->estado === 'PROGRAMADO' && now()->toDateString() === $plan->inicio->toDateString(),
                        'El recorrido debe estar programado para hoy.');
                    $errores = app(PlanificarDomicilio::class)->erroresEquipo($plan->inicio, $plan->fin, $plan->integrantes, $plan->servicios->modelKeys(), $plan->vehiculo, $plan->getKey());
                    if ($errores) {
                        throw ValidationException::withMessages(['recorrido' => $errores]);
                    }
                    $plan->update(['estado' => 'EN_CURSO', 'inicio_real' => now()]);
                } else {
                    $pendientes = $plan->visitas()->where(fn ($q) => $q->whereNotIn('estado', ['COMPLETADO', 'CANCELADO'])
                        ->orWhereNotNull('incidencia')->orWhere(fn ($v) => $v->where('estado', 'COMPLETADO')->whereNull('salida_real')))->exists();
                    $this->validar($plan->estado === 'EN_CURSO' && ! $pendientes, 'Hay visitas, incidencias o salidas pendientes.');
                    $plan->update(['estado' => 'FINALIZADO', 'fin_real' => now()]);
                }
            }
            AuditService::log('RECORRIDO_'.strtoupper($accion), 'DOMICILIOS', [], $plan);
        }, 3);
    }

    public function visita(PlanificacionDomicilio $plan, ServicioDomicilio $visita, Usuario $usuario, string $accion, ?string $incidencia): void
    {
        DB::transaction(function () use ($plan, $visita, $usuario, $accion, $incidencia) {
            $plan = PlanificacionDomicilio::whereKey($plan)->lockForUpdate()->firstOrFail();
            $cita = Cita::whereKey($visita->id_cita)->lockForUpdate()->firstOrFail();
            $visita = $plan->visitas()->whereKey($visita)->lockForUpdate()->firstOrFail();
            if (in_array($accion, ['resolver', 'cancelar'], true)) {
                app(PlanificarDomicilio::class)->gestionar($usuario);
                $this->validar(in_array($plan->estado, ['PROGRAMADO', 'EN_CURSO'], true), 'El recorrido está cerrado.');
                if ($accion === 'cancelar') {
                    $this->validar(filled($incidencia) && in_array($visita->estado, ['PENDIENTE', 'EN_RUTA', 'EN_DOMICILIO'], true)
                        && ! $cita->atenciones()->exists(), 'Indica el motivo y resuelve primero cualquier atención registrada.');
                    $visita->update(['estado' => 'CANCELADO', 'incidencia' => null]);
                    $cita->update(['estado' => 'CANCELADA', 'motivo_cancelacion' => mb_substr($incidencia, 0, 255)]);
                } else {
                    $this->validar(filled($visita->incidencia) && filled($incidencia), 'Registra cómo se resolvió la incidencia.');
                    $visita->update(['incidencia' => null]);
                }
            } else {
                $this->autorizarEquipo($plan, $usuario);
                $this->validar($plan->estado === 'EN_CURSO', 'Inicia el recorrido antes de operar una visita.');
                if ($accion === 'incidencia') {
                    $this->validar(filled($incidencia) && $visita->estado !== 'CANCELADO', 'Describe la incidencia.');
                    $visita->update(['incidencia' => $incidencia]);
                } else {
                    $this->validar(! $visita->incidencia, 'Recepción debe resolver la incidencia primero.');
                    [$estado, $nuevo, $campo] = match ($accion) {
                        'desplazar' => ['PENDIENTE', 'EN_RUTA', 'desplazamiento_real'],
                        'llegar' => ['EN_RUTA', 'EN_DOMICILIO', 'llegada_real'],
                        'atender' => ['EN_DOMICILIO', 'EN_ATENCION', 'atencion_real'],
                        'salir' => ['COMPLETADO', 'COMPLETADO', 'salida_real'],
                    };
                    $this->validar($visita->estado === $estado && ! $visita->{$campo}, 'La visita no admite esta transición.');
                    if ($accion === 'desplazar') {
                        $anterior = $plan->visitas()->whereKeyNot($visita->getKey())->whereHas('cita', fn ($q) => $q->where('fecha_hora_inicio', '<', $cita->fecha_hora_inicio))
                            ->where('estado', '!=', 'CANCELADO')->whereNull('salida_real')->exists();
                        $this->validar(! $anterior, 'Registra la salida de la visita anterior antes de continuar.');
                    }
                    if ($accion === 'atender') {
                        abort_unless($usuario->hasRole(['SPA', 'VETERINARIO']) && $usuario->canAccessModule('atenciones', 'write'), 403);
                        $cita->update(['estado' => 'EN_ATENCION']);
                    }
                    if ($accion === 'salir') {
                        $this->validar($cita->atenciones()->terminadas()->exists(), 'Finaliza la atención estética antes de registrar la salida.');
                    }
                    $visita->update(['estado' => $nuevo, $campo => now()]);
                }
            }
            AuditService::log('VISITA_'.strtoupper($accion), 'DOMICILIOS', ['incidencia' => $incidencia], $visita);
        }, 3);
    }

    private function validar(bool $valido, string $mensaje): void
    {
        if (! $valido) {
            throw ValidationException::withMessages(['recorrido' => $mensaje]);
        }
    }
}
