<?php

namespace App\Modulos\ComprasProveedores\Services;

use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\ComprasProveedores\Models\Proveedor;
use App\Modulos\InventarioProductos\Services\AccesoInventario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CatalogoProveedores
{
    public static function nit(?string $nit): ?string
    {
        $n = preg_replace('/[\s-]+/u', '', strtoupper(trim((string) $nit)));

        return $n !== '' ? $n : null;
    }

    public function guardar(array $datos, ?Proveedor $actual = null): Proveedor
    {
        AccesoInventario::admin('compras');
        $v = Validator::make(array_merge($actual?->toArray() ?? ['estado' => 'ACTIVO'], $datos), [
            'nombre' => ['required', 'string', 'max:100'], 'nit' => ['nullable', 'string', 'max:50'], 'telefono' => ['nullable', 'string', 'max:20'],
            'email' => ['nullable', 'email', 'max:100'], 'direccion' => ['nullable', 'string', 'max:255'], 'tipo_productos' => ['nullable', 'string', 'max:255'], 'estado' => ['required', 'in:ACTIVO,INACTIVO'],
        ])->validate();

        return DB::transaction(function () use ($v, $actual) {
            // Una fila común serializa también altas de NIT por usuarios distintos.
            DB::table('control_caja')->where('id', 1)->lockForUpdate()->firstOrFail();
            $v['nit_normalizado'] = self::nit($v['nit'] ?? null);
            if ($v['nit_normalizado']) {
                $existente = Proveedor::where('id_proveedor', '!=', $actual?->id_proveedor ?? 0)->get()->first(fn ($p) => self::nit($p->nit) === $v['nit_normalizado']);
                if ($existente) {
                    throw ValidationException::withMessages(['nit' => "El NIT corresponde al proveedor #{$existente->id_proveedor}: {$existente->nombre}."]);
                }
            }
            $p = $actual ? Proveedor::whereKey($actual->id_proveedor)->lockForUpdate()->firstOrFail() : new Proveedor;
            $antes = $p->exists ? $p->toArray() : null;
            $p->fill($v)->save();
            AuditService::log($actual ? 'EDITAR_PROVEEDOR' : 'CREAR_PROVEEDOR', 'COMPRAS', ['antes' => $antes, 'despues' => $p->toArray()], $p);

            return $p;
        });
    }
}
