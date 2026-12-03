<?php

namespace App\Modulos\InventarioProductos\Models;

use App\Modulos\ComprasProveedores\Models\DetalleCompra;
use Carbon\Carbon;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\BelongsTo;
use Illuminate\Database\Eloquent\Relations\HasMany;

#[\Illuminate\Database\Eloquent\Attributes\UseFactory(\Database\Factories\LoteFactory::class)]
class Lote extends Model
{
    use HasFactory;

    protected $table = 'lotes';

    protected $primaryKey = 'id_lote';

    public $timestamps = false;

    protected $fillable = [
        'id_lote', 'id_producto', 'id_detalle_compra', 'numero_lote',
        'fecha_vencimiento', 'estado', 'numero_normalizado',
    ];

    public function scopeConAlertaVencimiento(Builder $query, Carbon $hoy): Builder
    {
        return $query->where('estado', 'ACTIVO')
            ->whereNotNull('fecha_vencimiento')
            ->whereDate('fecha_vencimiento', '<=', $hoy->copy()->addDays(30)->toDateString());
    }

    public function clasificacionVencimiento(?Carbon $hoy = null): ?string
    {
        if (! $this->fecha_vencimiento) {
            return null;
        }
        $hoy = ($hoy ?? Carbon::today())->copy()->startOfDay();
        $fecha = Carbon::parse($this->fecha_vencimiento)->startOfDay();
        if ($fecha->lt($hoy)) {
            return 'VENCIDO';
        }

        return $fecha->lte($hoy->copy()->addDays(30)) ? 'POR_VENCER' : null;
    }

    public function producto(): BelongsTo
    {
        return $this->belongsTo(Producto::class, 'id_producto', 'id_producto');
    }

    public function detalleCompra(): BelongsTo
    {
        return $this->belongsTo(DetalleCompra::class, 'id_detalle_compra', 'id_detalle_compra');
    }

    public function movimientoInventarios(): HasMany
    {
        return $this->hasMany(MovimientoInventario::class, 'id_lote', 'id_lote');
    }
}
