<?php

namespace App\Modulos\ServiciosEspeciales\Services;

use App\Modulos\AdministracionSeguridad\Models\Usuario;

class AccesoSuscripciones
{
    public static function configuraPaquetes(?Usuario $usuario, string $operacion = 'view'): bool
    {
        return $usuario?->estado === 'ACTIVO'
            && $usuario->hasRole(['SUPER_ADMIN', 'ADMIN'])
            && $usuario->canAccessModule('paquetes', $operacion);
    }

    public static function recepcion(?Usuario $usuario): bool
    {
        return $usuario?->hasRole(['RECEPCION', 'SUPER_ADMIN']) ?? false;
    }

    public static function consultaSesiones(?Usuario $usuario): bool
    {
        return self::recepcion($usuario)
            || ($usuario?->hasRole('SPA') && $usuario->canAccessModule('atenciones'));
    }

    public static function registraEstetica(?Usuario $usuario): bool
    {
        return $usuario?->hasRole(['SPA', 'SUPER_ADMIN']) && $usuario->canAccessModule('atenciones', 'write');
    }
}
