<?php

namespace App\Modulos\Integraciones\Models;

use App\Modulos\ClientesMascotas\Models\Propietario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class VerificacionN8n extends Model
{
    protected $table = 'n8n_verificaciones';

    protected $primaryKey = 'id_verificacion';

    protected $fillable = [
        'id_propietario',
        'canal_id',
        'codigo_hash',
        'intentos',
        'expira_en',
        'verificado_en',
        'sesion_hash',
        'sesion_expira_en',
    ];

    protected $hidden = [
        'codigo_hash',
        'sesion_hash',
    ];

    protected $casts = [
        'intentos' => 'integer',
        'expira_en' => 'datetime',
        'verificado_en' => 'datetime',
        'sesion_expira_en' => 'datetime',
    ];

    public function propietario(): BelongsTo
    {
        return $this->belongsTo(
            Propietario::class,
            'id_propietario',
            'id_persona'
        );
    }
}
