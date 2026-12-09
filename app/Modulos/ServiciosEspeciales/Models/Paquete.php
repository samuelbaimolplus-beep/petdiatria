<?php

namespace App\Modulos\ServiciosEspeciales\Models;

use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[\Illuminate\Database\Eloquent\Attributes\UseFactory(\Database\Factories\PaqueteFactory::class)]
class Paquete extends Model
{
    use HasFactory;

    protected $table = 'paquetes';

    protected $primaryKey = 'id_paquete';

    public $timestamps = false;

    protected $fillable = [
        'id_paquete', 'nombre', 'descripcion', 'precio', 'estado', 'es_promocion', 'vigente_desde',
        'vigente_hasta', 'id_especie_promocion', 'descuento_porcentaje', 'tipo_paquete', 'frecuencia_dias',
    ];

    protected $casts = ['es_promocion' => 'boolean', 'vigente_desde' => 'date', 'vigente_hasta' => 'date'];

    public function totalPromocionCentavos(): int
    {
        $base = \App\Modulos\CajaPagos\Services\Moneda::centavos($this->precio);

        return $base - (int) round($base * ((float) $this->descuento_porcentaje / 100));
    }

    public function servicios(): BelongsToMany
    {
        return $this->belongsToMany(Servicio::class, 'detalle_paquetes', 'id_paquete', 'id_servicio');
    }

    public function detallePaquetes(): HasMany
    {
        return $this->hasMany(DetallePaquete::class, 'id_paquete', 'id_paquete');
    }

    public function suscripciones(): HasMany
    {
        return $this->hasMany(Suscripcion::class, 'id_paquete', 'id_paquete');
    }
}
