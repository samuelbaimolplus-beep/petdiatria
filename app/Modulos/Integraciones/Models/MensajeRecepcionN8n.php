<?php

namespace App\Modulos\Integraciones\Models;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class MensajeRecepcionN8n extends Model
{
    protected $table = 'n8n_mensajes_recepcion';

    protected $primaryKey = 'id_mensaje';

    protected $fillable = ['id_recepcionista', 'remitente', 'referencia', 'texto', 'estado', 'disponible_en'];

    protected $casts = ['leido_en' => 'datetime'];

    public function recepcionista(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_recepcionista');
    }
}
