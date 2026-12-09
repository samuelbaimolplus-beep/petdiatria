<?php

namespace App\Modulos\ClientesMascotas\Models;

use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class DatosReservaPaciente extends Model
{
    protected $table = 'datos_reserva_pacientes';

    protected $primaryKey = 'id_paciente';

    public $incrementing = false;

    protected $fillable = ['id_raza', 'peso_kg'];

    public function raza(): BelongsTo
    {
        return $this->belongsTo(Raza::class, 'id_raza', 'id_raza');
    }
}
