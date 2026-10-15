<?php

namespace App\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;

class Vehiculo extends Model
{
    use HasFactory;

    protected $table = 'vehiculos';

    protected $primaryKey = 'id_vehiculo';

    protected $fillable = ['placa', 'modelo', 'estado'];

    public function serviciosDomicilio(): HasMany
    {
        return $this->hasMany(ServicioDomicilio::class, 'id_vehiculo', 'id_vehiculo');
    }
}
