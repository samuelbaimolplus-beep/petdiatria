<?php

namespace App\Modulos\CajaPagos\Services;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use Illuminate\Validation\ValidationException;

class DescuentoManual
{
    public static function puedeAutorizar(?Usuario $usuario): bool
    {
        return $usuario?->hasRole(['SUPER_ADMIN', 'ADMIN', 'ADMINISTRADOR']) ?? false;
    }

    public static function autorizar(?Usuario $usuario, string $campo = 'descuento'): void
    {
        if (! self::puedeAutorizar($usuario)) {
            throw ValidationException::withMessages([$campo => 'El descuento requiere autorización de un administrador o superadministrador.']);
        }
    }
}
