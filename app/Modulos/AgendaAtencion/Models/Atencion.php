<?php

namespace App\Modulos\AgendaAtencion\Models;

use App\Modulos\CajaPagos\Models\PagoAtencion;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\GestionClinica\Models\AtencionVeterinaria;
use App\Modulos\GestionClinica\Models\ObservacionRegistro;
use App\Modulos\InventarioProductos\Models\UsoProductoAtencion;
use App\Modulos\ServiciosEspeciales\Models\AtencionEstetica;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Database\Factories\AtencionFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Casts\Attribute;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Eloquent\Relations\HasOne;

#[UseFactory(AtencionFactory::class)]
class Atencion extends Model
{
    use HasFactory;

    public const ESTADOS_EN_ESPERA = ['PENDIENTE', 'EN_ESPERA'];

    public const ESTADOS_TERMINADOS = ['FINALIZADA', 'COMPLETADA'];

    // EN_PROCESO se admite únicamente como alias histórico de EN_CURSO.
    public const ESTADOS_EN_CURSO = ['EN_CURSO', 'EN_PROCESO'];

    protected function estado(): Attribute
    {
        $normalizar = static fn ($estado) => match ($estado) {
            'EN_ESPERA' => 'PENDIENTE',
            'EN_PROCESO' => 'EN_CURSO',
            default => $estado,
        };

        return Attribute::make(get: $normalizar, set: $normalizar);
    }

    public function scopeEnCurso(Builder $query): Builder
    {
        return $query->whereIn('estado', self::ESTADOS_EN_CURSO);
    }

    public function scopeTerminadas(Builder $query): Builder
    {
        return $query->whereIn('estado', self::ESTADOS_TERMINADOS);
    }

    public function scopeAsignadasA(Builder $query, int $profesional): Builder
    {
        return $query->where(fn (Builder $q) => $q
            ->whereHas('participaciones', fn (Builder $p) => $p->where('id_profesional', $profesional))
            ->orWhereHas('cita', fn (Builder $c) => $c->where('id_profesional', $profesional)));
    }

    protected $table = 'atenciones';

    protected $primaryKey = 'id_atencion';

    public $timestamps = false;

    protected $fillable = [
        'id_atencion', 'id_paciente', 'id_cita', 'fecha_hora_inicio',
        'fecha_hora_fin', 'estado', 'observaciones', 'recomendaciones', 'total_final', 'es_urgencia', 'motivo_urgencia', 'id_promocion', 'motivo_gratuidad', 'costo_domicilio',
    ];

    public function paciente(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'id_paciente', 'id_paciente');
    }

    public function cita(): BelongsTo
    {
        return $this->belongsTo(Cita::class, 'id_cita', 'id_cita');
    }

    public function atencionVeterinaria(): HasOne
    {
        return $this->hasOne(AtencionVeterinaria::class, 'id_atencion', 'id_atencion');
    }

    public function atencionEstetica(): HasOne
    {
        return $this->hasOne(AtencionEstetica::class, 'id_atencion', 'id_atencion');
    }

    public function participaciones(): HasMany
    {
        return $this->hasMany(ParticipacionAtencion::class, 'id_atencion', 'id_atencion');
    }

    public function profesionales(): BelongsToMany
    {
        return $this->belongsToMany(Profesional::class, 'participacion_atencions', 'id_atencion', 'id_profesional');
    }

    public function getProfesionalAttribute(): ?Profesional
    {
        return $this->profesionales->first() ?? $this->cita?->profesional;
    }

    public function atencionServicios(): HasMany
    {
        return $this->hasMany(AtencionServicio::class, 'id_atencion', 'id_atencion');
    }

    public function usosProductoAtencion(): HasMany
    {
        return $this->hasMany(UsoProductoAtencion::class, 'id_atencion', 'id_atencion');
    }

    public function pagoAtencions(): HasMany
    {
        return $this->hasMany(PagoAtencion::class, 'id_atencion', 'id_atencion');
    }

    public function recordatorios(): HasMany
    {
        return $this->hasMany(Recordatorio::class, 'id_atencion_origen', 'id_atencion');
    }

    public function observacionesRegistros(): HasMany
    {
        return $this->hasMany(ObservacionRegistro::class, 'id_atencion', 'id_atencion')->orderBy('fecha_hora', 'desc');
    }

    public function getTotalPagadoAttribute(): float
    {
        return (float) $this->pagoAtencions()->whereHas('pago', function ($query) {
            $query->whereNull('estado')->orWhere('estado', '!=', 'ANULADO');
        })->sum('monto_aplicado');
    }

    public function getSaldoPendienteAttribute(): float
    {
        $total = (float) ($this->total_final ?? 0);
        $pagado = $this->total_pagado;

        return max(0, $total - $pagado);
    }

    public function getEstaPagadaAttribute(): bool
    {
        return $this->total_final > 0 && $this->saldo_pendiente < 0.005;
    }

    public function getDescuentosCobroAttribute(): float
    {
        return (float) $this->pagoAtencions()->whereHas('pago', fn ($q) => $q->whereNull('estado')->orWhere('estado', '!=', 'ANULADO'))->sum('descuento_aplicado');
    }
}
