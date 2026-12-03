<?php

namespace App\Modulos\CajaPagos\Services;

use Illuminate\Validation\ValidationException;

class Moneda
{
    public static function subtotal(int $cantidadCentesimas, int $precioCentavos): int
    {
        if ($cantidadCentesimas < 0 || $precioCentavos < 0 || ($precioCentavos > 0 && $cantidadCentesimas > intdiv(999999999900, $precioCentavos))) {
            throw ValidationException::withMessages(['monto' => 'El subtotal excede el límite permitido.']);
        }

        return intdiv($cantidadCentesimas * $precioCentavos + 50, 100);
    }

    public static function centavos(mixed $valor): int
    {
        $valor = (string) $valor;
        if (! preg_match('/^(-?)(\d{1,9})(?:\.(\d{1,2}))?$/D', $valor, $m)) {
            throw ValidationException::withMessages(['monto' => 'Use un importe con un máximo de dos decimales.']);
        }

        return ($m[1] === '-' ? -1 : 1) * ((int) $m[2] * 100 + (int) str_pad($m[3] ?? '', 2, '0'));
    }

    public static function decimal(int $centavos): string
    {
        return ($centavos < 0 ? '-' : '').intdiv(abs($centavos), 100).'.'.str_pad((string) (abs($centavos) % 100), 2, '0', STR_PAD_LEFT);
    }
}
