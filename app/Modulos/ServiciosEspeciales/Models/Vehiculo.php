<?php

namespace App\Modulos\ServiciosEspeciales\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehiculo extends Model
{
    protected $primaryKey = 'id_vehiculo';
    protected $table = 'vehiculos';
    public $timestamps = false;
    protected $fillable = ['placa', 'modelo', 'estado'];

    public function solicitudes(): HasMany
    {
        return $this->hasMany(ServicioDomicilio::class, 'id_vehiculo');
    }
}
