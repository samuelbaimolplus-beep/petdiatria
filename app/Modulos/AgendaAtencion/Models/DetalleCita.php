<?php

namespace App\Modulos\AgendaAtencion\Models;

use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[\Illuminate\Database\Eloquent\Attributes\UseFactory(\Database\Factories\DetalleCitaFactory::class)]
class DetalleCita extends Model
{
    use HasFactory;

    protected $table = 'detalle_citas';

    protected $primaryKey = 'id_detalle_cita';

    public $timestamps = false;

    protected $fillable = [
        'id_detalle_cita', 'id_cita', 'id_servicio', 'costo_estimado', 'tiempo_estimado_minutos',
    ];

    public function cita(): BelongsTo
    {
        return $this->belongsTo(Cita::class, 'id_cita', 'id_cita');
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class, 'id_servicio', 'id_servicio');
    }
}
