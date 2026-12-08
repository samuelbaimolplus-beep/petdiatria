<?php

namespace App\Modulos\ServiciosProfesionales\Models;

use App\Modulos\ClientesMascotas\Models\Especie;
use App\Modulos\AgendaAtencion\Models\AtencionServicio;
use App\Modulos\AgendaAtencion\Models\DetalleCita;
use App\Modulos\AgendaAtencion\Models\Recordatorio;
use App\Modulos\ServiciosEspeciales\Models\DetallePaquete;
use App\Modulos\ServiciosEspeciales\Models\Paquete;
use Database\Factories\ServicioFactory;
use Illuminate\Database\Eloquent\Attributes\UseFactory;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsToMany;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[UseFactory(ServicioFactory::class)]
class Servicio extends Model
{
    use HasFactory;

    public function validarEspecie(?Especie $especie, string $campo = 'id_paciente'): void
    {
        if ($this->categoria === 'ESTETICA') {
            Especie::validarEstetica($especie, $campo);
        }
    }

    public function scopeEsteticaDomicilio(Builder $query): Builder
    {
        return $query->where('servicios.estado', 'ACTIVO')->where('categoria', 'ESTETICA')->where('disponible_domicilio', true);
    }

    protected $table = 'servicios';

    protected $primaryKey = 'id_servicio';

    public $timestamps = false;

    protected $fillable = [
        'id_servicio', 'nombre', 'categoria', 'descripcion', 'observaciones',
        'precio_base', 'disponible_domicilio', 'estado',
    ];

    public function tarifasEspecie(): HasMany
    {
        return $this->hasMany(TarifaServicioEspecie::class, 'id_servicio');
    }

    public function precioParaEspecie(?int $especie): string
    {
        return (string) ($this->tarifasEspecie->firstWhere('id_especie', $especie)?->precio ?? $this->precio_base ?? '0');
    }

    public function profesionales(): BelongsToMany
    {
        return $this->belongsToMany(
            Profesional::class,
            'profesional_servicio',
            'id_servicio',
            'id_profesional',
            null,
            'id_persona'
        );
    }

    public function paquetes(): BelongsToMany
    {
        return $this->belongsToMany(Paquete::class, 'detalle_paquetes', 'id_servicio', 'id_paquete');
    }

    public function tiemposEstimados(): HasMany
    {
        return $this->hasMany(TiempoEstimado::class, 'id_servicio', 'id_servicio');
    }

    public function detalleCitas(): HasMany
    {
        return $this->hasMany(DetalleCita::class, 'id_servicio', 'id_servicio');
    }

    public function atencionServicios(): HasMany
    {
        return $this->hasMany(AtencionServicio::class, 'id_servicio', 'id_servicio');
    }

    public function detallePaquetes(): HasMany
    {
        return $this->hasMany(DetallePaquete::class, 'id_servicio', 'id_servicio');
    }

    public function recordatorios(): HasMany
    {
        return $this->hasMany(Recordatorio::class, 'id_servicio', 'id_servicio');
    }
}
