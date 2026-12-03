<?php

namespace App\Modulos\AdministracionSeguridad\Models;

use App\Modulos\CajaPagos\Models\AplicacionPago;
use App\Modulos\GestionClinica\Models\Tratamiento;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[\Illuminate\Database\Eloquent\Attributes\UseFactory(\Database\Factories\CargoFactory::class)]
class Cargo extends Model
{
    use HasFactory;

    protected $table = 'cargos';

    protected $primaryKey = 'id_cargo';

    public $timestamps = false;

    protected $fillable = [
        'id_cargo', 'id_cuenta', 'id_tratamiento', 'fecha_hora', 'concepto',
        'monto', 'descuento', 'estado', 'observaciones',
    ];

    public function saldoCentavos(): int
    {
        $pagado = $this->relationLoaded('aplicacionesPago')
            ? $this->aplicacionesPago->filter(fn ($a) => $a->pago && $a->pago->estado !== 'ANULADO')->sum('monto_aplicado')
            : $this->aplicacionesPago()->whereHas('pago', fn ($q) => $q->where('estado', '!=', 'ANULADO')->orWhereNull('estado'))->sum('monto_aplicado');

        return max(0, \App\Modulos\CajaPagos\Services\Moneda::centavos($this->monto ?? 0)
            - \App\Modulos\CajaPagos\Services\Moneda::centavos($this->descuento ?? 0)
            - \App\Modulos\CajaPagos\Services\Moneda::centavos($pagado));
    }

    public function cuenta(): BelongsTo
    {
        return $this->belongsTo(Cuenta::class, 'id_cuenta', 'id_cuenta');
    }

    public function tratamiento(): BelongsTo
    {
        return $this->belongsTo(Tratamiento::class, 'id_tratamiento', 'id_tratamiento');
    }

    public function aplicacionesPago(): HasMany
    {
        return $this->hasMany(AplicacionPago::class, 'id_cargo', 'id_cargo');
    }
}
