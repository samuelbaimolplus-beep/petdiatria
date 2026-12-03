<?php

namespace App\Modulos\AdministracionSeguridad\Services;

use App\Modulos\AdministracionSeguridad\Models\Permiso;
use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Str;

class PermisosSistema
{
    /** Reutiliza las lecturas solo durante la petición HTTP actual. */
    public static function rolesVigentes(Usuario $usuario, bool $conPermisos = false): Collection
    {
        $request = app()->bound('request') ? request() : null;
        $cache = $request?->attributes->get('roles_por_usuario');
        $clave = ($usuario->getConnectionName() ?? config('database.default')).':'.$usuario->getKey();
        if (is_array($cache) && isset($cache[$clave])) {
            return $cache[$clave];
        }
        $consulta = $usuario->roles()
            ->where(fn ($q) => $q->whereNull('roles.estado')->orWhere('roles.estado', '!=', 'INACTIVO'));
        if (is_array($cache) || $conPermisos) {
            $consulta->with('permisos');
        }
        $roles = $consulta->get();
        if (is_array($cache)) {
            $cache[$clave] = $roles;
            $request->attributes->set('roles_por_usuario', $cache);
        }

        return $roles;
    }

    public const BASE = [
        'usuarios' => ['SUPER_ADMIN'], 'accesos' => ['SUPER_ADMIN'], 'auditoria' => ['SUPER_ADMIN'],
        'profesionales' => ['ADMIN', 'ADMINISTRADOR', 'RECEPCION'],
        'clientes' => ['ADMIN', 'ADMINISTRADOR', 'RECEPCION', 'VETERINARIO', 'SPA', 'ESTETICO', 'TRANSPORTE'],
        'historial_clinico' => ['VETERINARIO'],
        'citas' => ['ADMIN', 'ADMINISTRADOR', 'RECEPCION', 'VETERINARIO', 'SPA', 'ESTETICO'],
        'atenciones' => ['ADMIN', 'ADMINISTRADOR', 'RECEPCION', 'VETERINARIO', 'SPA', 'ESTETICO'],
        'cirugias' => ['ADMIN', 'ADMINISTRADOR', 'VETERINARIO'],
        'reportes' => ['ADMIN', 'ADMINISTRADOR', 'RECEPCION', 'VETERINARIO'],
        'caja' => ['ADMIN', 'ADMINISTRADOR', 'RECEPCION'],
        'inventario' => ['ADMIN', 'ADMINISTRADOR', 'VETERINARIO'], 'compras' => ['ADMIN', 'ADMINISTRADOR'],
        'petshop' => ['ADMIN', 'ADMINISTRADOR', 'RECEPCION'], 'servicios' => ['ADMIN', 'ADMINISTRADOR'],
        'servicio_domicilio' => ['ADMIN', 'ADMINISTRADOR', 'RECEPCION', 'TRANSPORTE'],
        'paquetes' => ['ADMIN', 'ADMINISTRADOR'], 'recordatorios' => ['ADMIN', 'RECEPCION', 'VETERINARIO'],
        'internaciones' => ['ADMIN', 'ADMINISTRADOR', 'VETERINARIO'], 'configuracion' => ['ADMIN', 'ADMINISTRADOR'],
    ];

    public static function nombre(string $nombre): string
    {
        return strtoupper(preg_replace('/[\s-]+/u', '_', trim(Str::ascii($nombre))));
    }

    public static function permite(Usuario $usuario, string $modulo, string $accion = 'view'): bool
    {
        if ($usuario->estado !== 'ACTIVO') {
            return false;
        }
        $roles = self::rolesVigentes($usuario, conPermisos: true);
        $nombres = $roles->pluck('nombre')->map(fn ($n) => self::nombre($n));
        if ($nombres->contains('SUPER_ADMIN')) {
            return true;
        }
        if (in_array($modulo, ['usuarios', 'auditoria', 'usuarios.auditoria', 'accesos'], true)) {
            return false;
        }
        if ($accion === 'write' && $modulo === 'historial_clinico' && ! $nombres->contains('VETERINARIO')) {
            return false;
        }
        if ($accion === 'write' && in_array($modulo, ['profesionales', 'servicios', 'compras', 'paquetes', 'configuracion'], true)
            && ! $nombres->intersect(['ADMIN', 'ADMINISTRADOR'])->isNotEmpty()) {
            return false;
        }
        foreach ($roles as $rol) {
            $nombre = self::nombre($rol->nombre);
            if (! $rol->permisos_configurados && in_array($nombre, self::BASE[$modulo] ?? [], true)) {
                return true;
            }
            foreach ($rol->permisos as $permiso) {
                if (strtolower((string) $permiso->modulo) !== strtolower($modulo)) {
                    continue;
                }
                $codigo = strtoupper((string) ($permiso->codigo ?: $permiso->nombre));
                if ($accion === 'view' || str_starts_with($codigo, 'GESTIONAR_') || str_starts_with($codigo, 'CREAR_') || str_starts_with($codigo, 'EDITAR_')) {
                    return true;
                }
            }
        }

        return false;
    }

    public static function inicializar(): void
    {
        foreach (self::BASE as $modulo => $nombres) {
            foreach (['VER', 'GESTIONAR'] as $accion) {
                $codigo = $accion.'_'.strtoupper($modulo);
                $permiso = Permiso::firstOrCreate(['nombre' => $codigo], ['codigo' => $codigo, 'modulo' => $modulo, 'descripcion' => ($accion === 'VER' ? 'Consultar ' : 'Modificar ').str_replace('_', ' ', $modulo)]);
                $permiso->update(['codigo' => $codigo, 'modulo' => $modulo]);
            }
        }
        Permiso::firstOrCreate(['codigo' => 'CERRAR_CAJA'], ['nombre' => 'CERRAR_CAJA', 'modulo' => 'caja', 'descripcion' => 'Cerrar un período de caja']);
        foreach (Rol::all() as $rol) {
            if ($rol->permisos_configurados) {
                continue;
            }
            $nombre = self::nombre($rol->nombre);
            foreach (self::BASE as $modulo => $nombres) {
                if ($nombre !== 'SUPER_ADMIN' && ! in_array($nombre, $nombres, true)) {
                    continue;
                }
                $codigos = ['VER_'.strtoupper($modulo)];
                if (! ($modulo === 'profesionales' && $nombre === 'RECEPCION')) {
                    $codigos[] = 'GESTIONAR_'.strtoupper($modulo);
                }
                $rol->permisos()->syncWithoutDetaching(Permiso::whereIn('codigo', $codigos)->pluck('id_permiso')->all());
            }
            if (in_array($nombre, ['ADMIN', 'ADMINISTRADOR', 'SUPER_ADMIN'], true)) {
                $rol->permisos()->syncWithoutDetaching(Permiso::where('codigo', 'CERRAR_CAJA')->pluck('id_permiso')->all());
            }
            $rol->update(['permisos_configurados' => true]);
        }
    }
}
