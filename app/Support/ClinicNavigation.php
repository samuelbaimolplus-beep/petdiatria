<?php

namespace App\Support;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\PermisosSistema;
use App\Modulos\ServiciosEspeciales\Services\AccesoSuscripciones;

class ClinicNavigation
{
    public static function groups(?Usuario $user): array
    {
        $groups = [
            'Operación' => [
                'citas.index' => ['citas', 'Agenda', 'calendar', 'citas.*'],
                'clientes.index' => ['clientes', 'Clientes y mascotas', 'users', 'clientes.*', 'mascotas.*'],
                'atenciones.index' => ['atenciones', 'Atenciones', 'stethoscope', 'atenciones.*'],
                'historial.index' => ['historial_clinico', 'Historial clínico', 'book-open', 'historial.*'],
                'cirugias.index' => ['cirugias', 'Cirugías', 'scissors', 'cirugias.*'],
                'internaciones.index' => ['internaciones', 'Internación', 'bed', 'internaciones.*'],
                'profesionales.index' => ['profesionales', 'Profesionales', 'contact', 'profesionales.*'],
                'domicilios.index' => ['servicio_domicilio', 'Estética a domicilio', 'truck', 'domicilios.*'],
                'recordatorios.index' => ['recordatorios', 'Recordatorios', 'bell', 'recordatorios.*'],
            ],
            'Inventario y ventas' => [
                'caja.index' => ['caja', 'Caja y cobros', 'receipt', 'caja.*'],
                'inventario.index' => ['inventario', 'Medicamentos e insumos', 'package', 'inventario.productos.*', 'inventario.alertas'],
                'inventario.lotes.index' => ['inventario', 'Lotes y vencimientos', 'calendar-clock', 'inventario.lotes.*'],
                'inventario.movimientos' => ['inventario', 'Movimientos médicos', 'arrow-right-left'],
                'petshop.index' => ['petshop', 'Productos del Pet Shop', 'shopping-bag', 'petshop.*'],
                'petshop.movimientos' => ['petshop', 'Movimientos del Pet Shop', 'arrow-right-left'],
                'compras.index' => ['compras', 'Compras', 'shopping-cart', 'compras.*'],
                'compras.proveedores' => ['compras', 'Proveedores', 'truck'],
            ],
            'Catálogos e informes' => [
                'servicios.index' => ['servicios', 'Servicios', 'list', 'servicios.*'],
                'paquetes.suscripciones' => ['suscripciones', 'Suscripciones', 'boxes', 'paquetes.suscripciones.*'],
                'paquetes.index' => ['paquetes', 'Paquetes', 'boxes', 'paquetes.*'],
                'catalogo.especies-razas' => ['clientes', 'Especies y razas', 'dna', 'catalogo.*'],
                'reportes.index' => ['reportes', 'Reportes', 'bar-chart-2', 'reportes.*'],
                'reportes.vacunaciones' => ['reportes', 'Vacunaciones', 'shield-check'],
                'reportes.pacientes-atendidos' => ['reportes', 'Pacientes atendidos', 'activity'],
            ],
        ];

        $navigation = [];
        $allowed = [];
        foreach ($groups as $group => $links) {
            foreach ($links as $route => $link) {
                [$module, $label, $icon] = $link;
                $allowed[$module] ??= match ($module) {
                    'suscripciones' => AccesoSuscripciones::consultaSesiones($user),
                    'paquetes' => AccesoSuscripciones::configuraPaquetes($user),
                    default => $user?->canAccessModule($module) ?? false,
                };
                if (! $allowed[$module]) {
                    continue;
                }
                if ($route === 'catalogo.especies-razas' && ! $user->hasRole(['SUPER_ADMIN', 'ADMIN', 'ADMINISTRADOR'])) {
                    continue;
                }
                $navigation[$group][$route] = [
                    'label' => $label,
                    'icon' => $icon,
                    'patterns' => array_slice($link, 3),
                ];
            }
        }

        return $navigation;
    }

    public static function shortcuts(array $groups, ?Usuario $user, int $limit): array
    {
        $links = array_merge([], ...array_values($groups));
        $role = PermisosSistema::nombre((string) $user?->rol_principal);
        $priority = match ($role) {
            'RECEPCION' => ['citas.index', 'paquetes.suscripciones', 'clientes.index', 'caja.index'],
            'VETERINARIO' => ['atenciones.index', 'historial.index', 'citas.index', 'cirugias.index'],
            'SPA', 'ESTETICO' => ['atenciones.index', 'paquetes.suscripciones', 'citas.index', 'clientes.index'],
            'TRANSPORTE' => ['domicilios.index', 'clientes.index'],
            'CAJERO' => ['caja.index', 'petshop.index', 'reportes.index'],
            default => ['citas.index', 'atenciones.index', 'clientes.index', 'caja.index'],
        };

        $shortcuts = [];
        foreach ($priority as $route) {
            if (isset($links[$route])) {
                $shortcuts[$route] = $links[$route];
            }
        }

        return array_slice($shortcuts + $links, 0, $limit, true);
    }

    public static function activeRoute(array $groups): ?string
    {
        $links = array_merge([], ...array_values($groups));
        $current = request()->route()?->getName();
        if (isset($links[$current])) {
            return $current;
        }

        foreach ($links as $route => $link) {
            if ($link['patterns'] && request()->routeIs(...$link['patterns'])) {
                return $route;
            }
        }

        return null;
    }
}
