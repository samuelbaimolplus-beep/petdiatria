<?php

namespace App\Modulos\CajaPagos\Models;

use App\Modulos\AgendaAtencion\Models\Atencion;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[\Illuminate\Database\Eloquent\Attributes\UseFactory(\Database\Factories\PagoAtencionFactory::class)]
class PagoAtencion extends Model
{
    use HasFactory;

    protected $table = 'pago_atencions';

    protected $primaryKey = 'id_pago_atencion';

    public $timestamps = false;

    protected $fillable = [
        'id_pago_atencion', 'id_pago', 'id_atencion', 'monto_aplicado', 'descuento_aplicado', 'motivo_descuento',
    ];

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'id_pago', 'id_pago');
    }

    public function atencion(): BelongsTo
    {
        return $this->belongsTo(Atencion::class, 'id_atencion', 'id_atencion');
    }
}
