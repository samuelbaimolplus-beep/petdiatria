<?php

namespace App\Modulos\AgendaAtencion\Services;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\AtencionServicio;
use App\Modulos\CajaPagos\Services\DescuentoManual;
use App\Modulos\CajaPagos\Services\Moneda;
use Illuminate\Validation\ValidationException;

class ImporteServicioAtencion
{
    public const CANTIDAD = ['integer', 'between:1,2147483647'];

    public const IMPORTE = ['numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'];

    private const TOTAL_MAXIMO_CENTAVOS = 9999999999;

    public static function validar(array $linea, ?Usuario $usuario, string $prefijo = '', ?AtencionServicio $anterior = null): int
    {
        $precio = validator(['precio_unitario' => $linea['precio_unitario']], [
            'precio_unitario' => ['required', ...self::IMPORTE],
        ]);
        if ($precio->fails()) {
            throw ValidationException::withMessages([$prefijo.'precio_unitario' => 'El precio del servicio debe ser un importe válido con hasta dos decimales.']);
        }

        $precioCentavos = Moneda::centavos($linea['precio_unitario']);
        $cantidad = (int) $linea['cantidad'];
        if ($precioCentavos > 0 && $cantidad > intdiv(self::TOTAL_MAXIMO_CENTAVOS * 2, $precioCentavos)) {
            throw ValidationException::withMessages([$prefijo.'cantidad' => 'El importe de la línea excede el límite permitido.']);
        }
        $bruto = $cantidad * $precioCentavos;
        $descuento = Moneda::centavos($linea['descuento'] ?? 0);
        $descuentoAnterior = Moneda::centavos($anterior?->descuento ?? 0);
        $cambiaBase = $anterior && (
            (int) $linea['cantidad'] !== (int) $anterior->cantidad
            || $precioCentavos !== Moneda::centavos($anterior->precio_unitario ?? 0)
            || (int) $linea['id_servicio'] !== (int) $anterior->id_servicio
            || (int) $linea['id_atencion'] !== (int) $anterior->id_atencion
        );
        if ($descuento !== $descuentoAnterior || ($descuento > 0 && $cambiaBase)) {
            DescuentoManual::autorizar($usuario, $prefijo.'descuento');
        }
        if ($descuento < 0 || $descuento > $bruto) {
            throw ValidationException::withMessages([$prefijo.'descuento' => 'El descuento no puede superar el importe del servicio ni ser negativo.']);
        }

        return $bruto - $descuento;
    }

    public static function total(Atencion $atencion): string
    {
        $servicios = $atencion->atencionServicios()->get()->sum(
            fn (AtencionServicio $linea) => max(0, (int) $linea->cantidad * Moneda::centavos($linea->precio_unitario ?? 0)
                - max(0, Moneda::centavos($linea->descuento ?? 0)))
        );
        $total = max(0, $servicios + Moneda::centavos($atencion->costo_domicilio ?? 0)
            - (int) round($atencion->descuentos_cobro * 100));
        if ($total < (int) round($atencion->total_pagado * 100)) {
            throw ValidationException::withMessages(['error' => 'El cambio dejaría el total por debajo de lo pagado. Revise los cobros primero.']);
        }

        return self::decimalTotal($total);
    }

    public static function decimalTotal(int $centavos): string
    {
        if ($centavos > self::TOTAL_MAXIMO_CENTAVOS) {
            throw ValidationException::withMessages(['monto' => 'El total de la atención excede el límite permitido.']);
        }

        return Moneda::decimal($centavos);
    }
}
