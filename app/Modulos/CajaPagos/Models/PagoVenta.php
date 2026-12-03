<?php

namespace App\Modulos\CajaPagos\Models;

use App\Modulos\InventarioProductos\Models\Venta;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;

#[\Illuminate\Database\Eloquent\Attributes\UseFactory(\Database\Factories\PagoVentaFactory::class)]
class PagoVenta extends Model
{
    use HasFactory;

    protected $table = 'pago_ventas';

    protected $primaryKey = 'id_pago_venta';

    public $timestamps = false;

    protected $fillable = [
        'id_pago_venta', 'id_pago', 'id_venta', 'monto_aplicado',
    ];

    public function pago(): BelongsTo
    {
        return $this->belongsTo(Pago::class, 'id_pago', 'id_pago');
    }

    public function venta(): BelongsTo
    {
        return $this->belongsTo(Venta::class, 'id_venta', 'id_venta');
    }
}
