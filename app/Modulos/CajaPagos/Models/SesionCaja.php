<?php

namespace App\Modulos\CajaPagos\Models;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

class SesionCaja extends Model
{
    protected $table = 'sesiones_caja';

    public $timestamps = false;

    protected $fillable = ['id_responsable', 'apertura', 'monto_inicial', 'observaciones', 'cierre'];

    protected $casts = ['apertura' => 'datetime', 'cierre' => 'datetime', 'monto_inicial' => 'decimal:2'];

    public function devoluciones(): HasMany
    {
        return $this->hasMany(DevolucionPago::class, 'id_sesion_caja');
    }

    public function responsable(): BelongsTo
    {
        return $this->belongsTo(Usuario::class, 'id_responsable', 'id_usuario');
    }
}
