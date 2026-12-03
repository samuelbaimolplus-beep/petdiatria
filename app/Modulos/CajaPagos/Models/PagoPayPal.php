<?php

namespace App\Modulos\CajaPagos\Models;

use App\Modulos\AgendaAtencion\Models\Atencion;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

class PagoPayPal extends Model
{
    protected $table = 'pagos_paypal';

    public $incrementing = false;

    protected $keyType = 'string';

    protected $guarded = [];

    protected $hidden = ['token_acceso'];

    protected function casts(): array
    {
        return [
            'monto_bob' => 'decimal:2',
            'monto_usd' => 'decimal:2',
            'tipo_cambio' => 'decimal:6',
        ];
    }

    public function atencion(): BelongsTo
    {
        return $this->belongsTo(Atencion::class, 'id_atencion', 'id_atencion');
    }

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'id_pago', 'id_pago');
    }
}
