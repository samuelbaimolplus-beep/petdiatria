<?php

namespace App\Modulos\Integraciones\Models;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class ContactoRecepcionN8n extends Model
{
    protected $table = 'n8n_contactos_recepcion';

    protected $primaryKey = 'id_contacto';

    protected $fillable = ['id_propietario', 'canal_id', 'clave', 'motivo', 'atendido_en', 'id_paciente', 'id_servicio', 'fecha_preferida'];

    public const PENDIENTE = 'PENDIENTE';

    public const EN_ATENCION = 'EN_ATENCION';

    public const CERRADA = 'CERRADA';

    public function mensajes(): HasMany
    {
        return $this->hasMany(MensajeRecepcionN8n::class, 'id_contacto');
    }

    public function recepcionista(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_recepcionista');
    }

    public function mascota(): BelongsTo
    {
        return $this->belongsTo(Paciente::class, 'id_paciente');
    }

    public function servicio(): BelongsTo
    {
        return $this->belongsTo(Servicio::class, 'id_servicio');
    }

    public function propietario(): BelongsTo
    {
        return $this->belongsTo(Propietario::class, 'id_propietario');
    }
}
