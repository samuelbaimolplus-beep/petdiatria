<?php

namespace App\Modulos\InventarioProductos\Services;

use App\Modulos\InventarioProductos\Models\Producto;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class AccesoInventario
{
    public static function esAdmin(): bool
    {
        return Auth::user()?->hasRole(['SUPER_ADMIN', 'ADMIN', 'ADMINISTRADOR']) ?? false;
    }

    public static function admin(string $modulo): void
    {
        abort_unless(self::esAdmin() && Auth::user()?->canAccessModule($modulo, 'write'), 403, 'Se requiere administración autorizada.');
    }

    public static function modulo(Producto $p, string $modulo, bool $escribir = false): void
    {
        abort_unless(Auth::user()?->canAccessModule($modulo, $escribir ? 'write' : 'view'), 403);
        $usos = $modulo === 'petshop' ? ['PETSHOP', 'AMBOS'] : ['MEDICO', 'AMBOS'];
        abort_unless(in_array($p->uso_catalogo, $usos, true), 403, 'El producto no pertenece al catálogo autorizado.');
    }

    public static function catalogo(Producto $p): void
    {
        foreach (['inventario' => ['MEDICO', 'AMBOS'], 'petshop' => ['PETSHOP', 'AMBOS']] as $modulo => $usos) {
            if (in_array($p->uso_catalogo, $usos, true)) {
                self::admin($modulo);
            }
        }
    }

    public static function solicitud(Request $r): string
    {
        $m = $r->input('ambito', Auth::user()?->canAccessModule('inventario') ? 'inventario' : 'petshop');
        abort_unless(in_array($m, ['inventario', 'petshop'], true), 422);

        return $m;
    }
}
