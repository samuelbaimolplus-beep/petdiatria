<?php

namespace App\Modulos\CajaPagos\Models;

use Illuminate\Database\Eloquent\Factories\HasFactory;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Support\Str;

#[\Illuminate\Database\Eloquent\Attributes\UseFactory(\Database\Factories\MetodoPagoFactory::class)]
class MetodoPago extends Model
{
    use HasFactory;

    protected $table = 'metodos_pago';

    protected $primaryKey = 'id_metodo_pago';

    public $timestamps = false;

    protected $fillable = [
        'id_metodo_pago', 'nombre', 'estado',
    ];

    public function esTarjeta(): bool
    {
        $nombre = strtoupper(Str::ascii((string) $this->nombre));
        $nombre = preg_replace('/[^A-Z]/', '', $nombre);

        return in_array($nombre, ['CREDITO', 'DEBITO', 'TARJETACREDITO', 'TARJETADECREDITO', 'TARJETADEBITO', 'TARJETADEDEBITO'], true);
    }

    public function detallePagos(): HasMany
    {
        return $this->hasMany(DetallePago::class, 'id_metodo_pago', 'id_metodo_pago');
    }
}
