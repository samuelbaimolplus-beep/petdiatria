<?php

namespace App\Modulos\ServiciosEspeciales\Models;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\ServiciosEspeciales\Services\PlanificarDomicilio;
use Database\Factories\ServicioDomicilioFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

#[UseFactory(ServicioDomicilioFactory::class)]
class ServicioDomicilio extends Model
{
    use HasFactory;

    public const ESTADOS_ACTIVOS = self::ACTIVOS;

    public const ACTIVOS = ['PENDIENTE', 'EN_RUTA', 'EN_DOMICILIO', 'EN_ATENCION'];

    public static function administra(Usuario $usuario): bool
    {
        return $usuario->hasRole(['SUPER_ADMIN', 'ADMIN', 'ADMINISTRADOR', 'RECEPCION']);
    }

    public function scopeVisiblesPara(Builder $query, Usuario $usuario): Builder
    {
        if (self::administra($usuario)) {
            return $query;
        }

        return $query->where(function ($q) use ($usuario) {
            $q->where(fn ($legacy) => $legacy
                ->when(PlanificarDomicilio::habilitado(), fn ($v) => $v->whereNull('id_planificacion'))
                ->whereHas('cita', fn ($c) => $c->where('id_profesional', $usuario->id_persona)));
            if (PlanificarDomicilio::habilitado()) {
                $q->orWhereHas('planificacion.integrantes', fn ($p) => $p->whereKey($usuario->id_persona));
            }
        });
    }

    public function accionesDisponibles(): array
    {
        if ($this->id_planificacion) {
            return [];
        }
        if ($this->cita?->atenciones->whereNotNull('estado')->where('estado', '!=', 'CANCELADA')->isNotEmpty()) {
            return [];
        }
        if (! $this->cita || in_array($this->cita->estado, ['COMPLETADA', 'ATENDIDA', 'CANCELADA', 'INASISTENCIA', 'NO_ASISTIO'], true)) {
            return [];
        }

        return match ($this->estado ?? 'PENDIENTE') {
            'PENDIENTE' => ['EN_RUTA' => 'Iniciar desplazamiento', 'CANCELADO' => 'Cancelar solicitud'],
            'EN_RUTA' => ['EN_DOMICILIO' => 'Registrar llegada', 'CANCELADO' => 'Cancelar solicitud'],
            'EN_DOMICILIO' => ['EN_ATENCION' => 'Iniciar servicio', 'CANCELADO' => 'Cancelar solicitud'],
            'EN_ATENCION' => ['COMPLETADO' => 'Finalizar servicio', 'CANCELADO' => 'Cancelar solicitud'],
            default => [],
        };
    }

    public function cambiarEstado(string $estado, Usuario $usuario): void
    {
        abort_unless($usuario->canAccessModule('servicio_domicilio', 'write'), 403);
        DB::transaction(function () use ($estado, $usuario) {
            // Siempre bloquear primero la cita, también al cancelar desde la agenda.
            $cita = Cita::whereKey($this->id_cita)->lockForUpdate()->firstOrFail();
            $actual = self::whereKey($this->getKey())->visiblesPara($usuario)->lockForUpdate()->first();
            abort_unless($actual, 403);
            $actual->setRelation('cita', $cita);
            if (! array_key_exists($estado, $actual->accionesDisponibles())) {
                throw ValidationException::withMessages(['estado' => 'Transición no permitida para esta solicitud o cita cerrada.']);
            }
            $actual->update(['estado' => $estado]);
            if (in_array($estado, ['EN_ATENCION', 'COMPLETADO', 'CANCELADO'], true)) {
                $cita->update(['estado' => match ($estado) {
                    'EN_ATENCION' => 'EN_ATENCION',
                    'COMPLETADO' => 'COMPLETADA',
                    'CANCELADO' => 'CANCELADA',
                }]);
            }
        });
        $this->refresh();
    }

    protected $table = 'servicio_domicilios';

    protected $primaryKey = 'id_servicio_domicilio';

    public $timestamps = false;

    protected $fillable = [
        'id_servicio_domicilio', 'id_cita', 'id_vehiculo', 'direccion', 'referencia',
        'id_planificacion', 'desplazamiento_real', 'llegada_real', 'atencion_real', 'salida_real', 'incidencia',
        'distancia_estimada', 'costo_domicilio', 'estado', 'notas_solicitud', 'conformidad',
    ];

    public function planificacion(): BelongsTo
    {
        return $this->belongsTo(PlanificacionDomicilio::class, 'id_planificacion');
    }

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class, 'id_vehiculo');
    }

    public function cita(): BelongsTo
    {
        return $this->belongsTo(Cita::class, 'id_cita', 'id_cita');
    }
}
