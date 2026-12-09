<?php

namespace App\Modulos\ServiciosEspeciales\Services;

use App\Modulos\CajaPagos\Services\Moneda;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Validation\ValidationException;

class PrecioPaqueteBanios
{
    public const MODALIDADES = [
        'BANIOS_SEMANAL' => ['sesiones' => 4, 'frecuencia' => 7],
        'BANIOS_QUINCENAL' => ['sesiones' => 2, 'frecuencia' => 14],
    ];

    public static function calcular(string $tarifa, int $sesiones, string $descuento): array
    {
        $unitario = Moneda::centavos($tarifa);
        $porcentaje = Moneda::centavos($descuento);
        $subtotal = $unitario * $sesiones;
        $total = intdiv($subtotal * (10000 - $porcentaje) + 5000, 10000);
        if ($unitario <= 0 || $porcentaje < 0 || $porcentaje >= 10000 || $total <= 0 || $total > 9999999999) {
            throw ValidationException::withMessages(['precio' => 'La tarifa y el descuento deben producir un precio positivo dentro del límite permitido.']);
        }

        return [
            'unitario' => Moneda::decimal($unitario),
            'sesiones' => $sesiones,
            'subtotal' => Moneda::decimal($subtotal),
            'descuento' => $descuento,
            'total' => Moneda::decimal($total),
        ];
    }

    public static function tarifas(Servicio $servicio): array
    {
        return ['base' => (string) $servicio->precio_base] +
            $servicio->tarifasEspecie->pluck('precio', 'id_especie')->all();
    }
}
