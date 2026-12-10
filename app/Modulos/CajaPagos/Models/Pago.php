<?php

namespace App\Modulos\CajaPagos\Models;

use App\Modulos\AdministracionSeguridad\Models\Cuenta;
use Carbon\CarbonInterface;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[\Illuminate\Database\Eloquent\Attributes\UseFactory(\Database\Factories\PagoFactory::class)]
class Pago extends Model
{
    use HasFactory;

    public function scopeIngresosEnPeriodo(Builder $query, CarbonInterface $desde, CarbonInterface $hasta): Builder
    {
        return $query->where(function ($q) {
            $q->whereNull('estado')->orWhere('estado', '!=', 'ANULADO');
        })->where('fecha_hora', '>=', $desde->copy()->startOfDay())
            ->where('fecha_hora', '<', $hasta->copy()->startOfDay()->addDay());
    }

    protected $table = 'pagos';

    protected $primaryKey = 'id_pago';

    public $timestamps = false;

    protected $fillable = [
        'id_sesion_caja',
        'id_pago', 'id_cuenta', 'id_cierre', 'fecha_hora', 'estado', 'observaciones', 'clave_operacion', 'operacion_huella', 'concepto', 'es_anticipo',
    ];

    protected $casts = ['es_anticipo' => 'boolean'];

    public function anticipoDisponibleCentavos(): int
    {
        if (! $this->es_anticipo || $this->estado !== 'COMPLETADO') {
            return 0;
        }
        $monto = $this->detallePagos()->sum('monto');
        $usado = $this->aplicaciones()->sum('monto_aplicado') + $this->pagoAtencions()->sum('monto_aplicado');

        return max(0, \App\Modulos\CajaPagos\Services\Moneda::centavos($monto) - \App\Modulos\CajaPagos\Services\Moneda::centavos($usado));
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class, 'id_cuenta', 'id_cuenta');
    }

    public function cierreCaja(): BelongsTo
    {
        return $this->belongsTo(CierreCaja::class, 'id_cierre', 'id_cierre');
    }

    public function detallePagos(): HasMany
    {
        return $this->hasMany(DetallePago::class, 'id_pago', 'id_pago');
    }

    public function aplicaciones(): HasMany
    {
        return $this->hasMany(AplicacionPago::class, 'id_pago', 'id_pago');
    }

    public function pagoAtencions(): HasMany
    {
        return $this->hasMany(PagoAtencion::class, 'id_pago', 'id_pago');
    }

    public function pagoVentas(): HasMany
    {
        return $this->hasMany(PagoVenta::class, 'id_pago', 'id_pago');
    }

    public function devoluciones(): HasMany
    {
        return $this->hasMany(DevolucionPago::class, 'id_pago', 'id_pago');
    }

    public function getMontoTotalAttribute(): float
    {
        if ($this->relationLoaded('detallePagos')) {
            return (float) $this->detallePagos->sum('monto');
        }

        return (float) $this->detallePagos()->sum('monto');
    }

    public function getMetodosTextoAttribute(): string
    {
        if ($this->relationLoaded('detallePagos')) {
            return $this->detallePagos->map(fn ($d) => $d->metodoPago?->nombre ?? 'N/A')->unique()->implode(', ');
        }

        return $this->detallePagos()->with('metodoPago')->get()->map(fn ($d) => $d->metodoPago?->nombre ?? 'N/A')->unique()->implode(', ');
    }
}
