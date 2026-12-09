<?php

namespace App\Http\Middleware;

use App\Modulos\InventarioProductos\Services\AccesoInventario;
use App\Modulos\ServiciosEspeciales\Services\AccesoSuscripciones;
use Closure;
use Illuminate\Http\Request;
use Symfony\Component\HttpFoundation\Response;

/**
 * Resuelve el módulo de autorización de cada recurso de la API.
 * Los recursos nuevos se deniegan por defecto hasta que se asignen a un módulo.
 */
class CheckApiModuleAccess
{
    private const MODULES = [
        'dashboard' => 'reportes',
        'pacientes' => 'clientes',
        'personas' => 'clientes',
        'propietarios' => 'clientes',
        'especies' => 'clientes',
        'razas' => 'clientes',
        'citas' => 'citas',
        'detalle_citas' => 'citas',
        'bloqueo_agendas' => 'citas',
        'horario_profesionales' => 'profesionales',
        'profesionales' => 'profesionales',
        'atenciones' => 'atenciones',
        'administracion_medicamentos' => 'historial_clinico',
        'atencion_esteticas' => 'atenciones',
        'atencion_servicios' => 'atenciones',
        'atencion_veterinarias' => 'historial_clinico',
        'participacion_atencions' => 'atenciones',
        'desparasitaciones' => 'historial_clinico',
        'diagnosticos' => 'historial_clinico',
        'estudio_laboratorios' => 'historial_clinico',
        'ficha_medicas' => 'historial_clinico',
        'recetas' => 'historial_clinico',
        'detalle_recetas' => 'historial_clinico',
        'registro_signos_vitales' => 'historial_clinico',
        'tratamientos' => 'historial_clinico',
        'vacunaciones' => 'historial_clinico',
        'cirugias' => 'cirugias',
        'internaciones' => 'internaciones',
        'seguimiento_internaciones' => 'internaciones',
        'compras' => 'compras',
        'detalle_compras' => 'compras',
        'proveedores' => 'compras',
        'productos' => 'inventario',
        'lotes' => 'inventario',
        'medicamentos' => 'inventario',
        'movimiento_inventarios' => 'inventario',
        'uso_producto_atencions' => 'inventario',
        'cargos' => 'caja',
        'cierre_cajas' => 'caja',
        'cuentas' => 'caja',
        'egresos_caja' => 'caja',
        'metodos_pago' => 'caja',
        'pagos' => 'caja',
        'pago_atencions' => 'caja',
        'pago_ventas' => 'caja',
        'aplicacion_pagos' => 'caja',
        'detalle_pagos' => 'caja',
        'devolucion_pagos' => 'caja',
        'ventas' => 'caja',
        'detalle_ventas' => 'caja',
        'paquetes' => 'paquetes',
        'detalle_paquetes' => 'paquetes',
        'procedimientos' => 'historial_clinico',
        'servicios' => 'servicios',
        'tiempos_estimados' => 'servicios',
        'ajustes_tiempo_razas' => 'servicios',
        'servicio_domicilios' => 'servicio_domicilio',
        'recordatorios' => 'recordatorios',
        'suscripciones' => 'configuracion',
        'permisos' => 'usuarios',
        'roles' => 'usuarios',
        'usuarios' => 'usuarios',
    ];

    public function handle(Request $request, Closure $next): Response
    {
        $segments = explode('/', (string) $request->route()?->uri());
        $resource = $segments[2] ?? '';
        $module = self::MODULES[$resource] ?? null;

        if ($module === null) {
            abort(403, 'El recurso API no tiene un módulo de permisos asignado.');
        }

        $user = $request->user();
        if (in_array($resource, ['paquetes', 'detalle_paquetes'], true)) {
            $operacion = $request->isMethodSafe() ? 'view' : 'write';
            abort_unless(AccesoSuscripciones::configuraPaquetes($user, $operacion), 403);
        }
        if ($resource === 'suscripciones' && AccesoSuscripciones::recepcion($user)) {
            return $next($request);
        }
        if (in_array($resource, ['productos', 'lotes', 'movimiento_inventarios'], true)) {
            $module = AccesoInventario::solicitud($request);
        }
        if ($resource === 'atencion_esteticas' && ! $request->isMethodSafe()) {
            abort_unless(AccesoSuscripciones::registraEstetica($user), 403);
        }
        if ($resource === 'uso_producto_atencions' && in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            abort_unless($user?->canWriteClinical() && $user?->canAccessModule('inventario'), 403);

            return $next($request);
        }

        // Los CRUD contables genéricos no ejecutan la operación completa ni garantizan
        // saldo, descuentos e idempotencia. La escritura usa los flujos de negocio.
        if (in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)
            && in_array($resource, ['pagos', 'detalle_pagos', 'pago_atencions', 'pago_ventas', 'aplicacion_pagos', 'devolucion_pagos', 'egresos_caja', 'ventas', 'detalle_ventas'], true)) {
            abort(403, 'Utilice el flujo de cobro, venta, egreso o anulación del panel; no se permite modificar piezas contables por separado.');
        }

        if ($user && in_array($request->method(), ['POST', 'PUT', 'PATCH', 'DELETE'], true)) {
            $clinicalResources = [
                'administracion_medicamentos', 'atencion_veterinarias', 'desparasitaciones',
                'diagnosticos', 'estudio_laboratorios', 'ficha_medicas', 'recetas', 'detalle_recetas',
                'registro_signos_vitales', 'tratamientos', 'vacunaciones', 'cirugias',
                'internaciones', 'seguimiento_internaciones', 'procedimientos',
            ];
            if (in_array($resource, $clinicalResources, true)) {
                if (! $user->canWriteClinical() || ! $user->canAccessModule($module, 'write')) {
                    abort(403, 'La escritura clínica está reservada a veterinarios y superadministradores autorizados.');
                }

                return $next($request);
            }
            // SEC-05: Modificación de catálogos y lotes de inventario reservada a administradores
            if (in_array($resource, ['productos', 'lotes', 'medicamentos'], true)) {
                $hasAdmin = $user->hasRole(['SUPER_ADMIN', 'ADMIN', 'ADMINISTRADOR']);
                if (! $hasAdmin) {
                    abort(403, 'La modificación del catálogo y lotes de inventario por API está reservada a administradores.');
                }
            }
        }

        return app(CheckModuleAccess::class)->handle($request, $next, $module);
    }
}
