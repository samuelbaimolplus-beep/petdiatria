<?php

namespace App\Modulos\Integraciones\Models;

use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class SolicitudCitaN8n extends Model
{
    protected $table = 'n8n_solicitudes_cita';

    protected $primaryKey = 'id_solicitud';

    protected $fillable = [
        'id_propietario', 'id_paciente', 'id_servicio', 'id_profesional', 'id_cita',
        'id_cita_original', 'clave', 'inicio', 'inicio_original', 'estado',
    ];

    protected $hidden = ['clave', 'inicio_original'];

    protected function casts(): array
    {
        return ['inicio' => 'datetime', 'inicio_original' => 'datetime'];
    }

    public function mascota(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'id_paciente');
    }

    public function cita(): BelongsTo
    {
        return $this->belongsTo(Cita::class, 'id_cita');
    }

    public function profesional(): BelongsTo
    {
        return $this->belongsTo(Profesional::class, 'id_profesional');
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class, 'id_servicio');
    }
}
