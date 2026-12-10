<?php

namespace App\Modulos\AgendaAtencion\Models;

use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[\Illuminate\Database\Eloquent\Attributes\UseFactory(\Database\Factories\AtencionServicioFactory::class)]
class AtencionServicio extends Model
{
    use HasFactory;

    protected $table = 'atencion_servicios';

    protected $primaryKey = 'id_atencion_servicio';

    public $timestamps = false;

    protected $fillable = [
        'id_atencion_servicio', 'id_atencion', 'id_servicio', 'cantidad',
        'precio_unitario', 'descuento', 'id_profesional_ejecutor',
    ];

    public function atencion(): BelongsTo
    {
        return $this->belongsTo(Atencion::class, 'id_atencion', 'id_atencion');
    }

    public function ejecutor(): BelongsTo
    {
        return $this->belongsTo(Profesional::class, 'id_profesional_ejecutor', 'id_persona');
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class, 'id_servicio', 'id_servicio');
    }
}
