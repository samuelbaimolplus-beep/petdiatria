<?php

namespace App\Modulos\ServiciosEspeciales\Models;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\ServiciosEspeciales\Services\PlanificarDomicilio;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

class PlanificacionDomicilio extends Model
{
    protected $table = 'planificaciones_domicilio';

    public $timestamps = false;

    protected $fillable = ['id_vehiculo', 'id_usuario', 'inicio', 'fin', 'traslado_minutos', 'observaciones', 'estado', 'inicio_real', 'fin_real'];

    protected $casts = ['inicio' => 'datetime', 'fin' => 'datetime', 'inicio_real' => 'datetime', 'fin_real' => 'datetime'];

    public function resolveRouteBinding($value, $field = null)
    {
        return PlanificarDomicilio::habilitado() ? parent::resolveRouteBinding($value, $field) : null;
    }

    public function integrantes(): BelongsToMany
    {
        return $this->belongsToMany(Profesional::class, 'planificacion_domicilio_profesionales', 'id_planificacion', 'id_profesional');
    }

    public function servicios(): BelongsToMany
    {
        return $this->belongsToMany(Servicio::class, 'planificacion_domicilio_servicios', 'id_planificacion', 'id_servicio');
    }

    public function vehiculo(): BelongsTo
    {
        return $this->belongsTo(Vehiculo::class, 'id_vehiculo');
    }

    public function visitas(): HasMany
    {
        return $this->hasMany(ServicioDomicilio::class, 'id_planificacion');
    }

    public function scopeVisiblesPara(Builder $query, Usuario $usuario): Builder
    {
        return ServicioDomicilio::administra($usuario) ? $query :
            $query->whereHas('integrantes', fn ($q) => $q->whereKey($usuario->id_persona));
    }
}
