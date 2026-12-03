@props(['user'])

@php
    $sections = match (true) {
        request()->routeIs('caja.*') && $user?->canAccessModule('caja') => [
            'Pagos y comprobantes' => route('caja.index').'#pagos',
            'Registrar cobro' => route('caja.cobro'),
            'Cuentas por cobrar' => route('caja.deudas'),
            'Historial de PayPal' => route('caja.paypal.create'),
            'Cierres de caja' => app(\App\Modulos\CajaPagos\Services\CierrePeriodo::class)->puedeCerrar($user) ? route('caja.cierre') : null,
        ],
        request()->routeIs('inventario.*') && $user?->canAccessModule('inventario') => [
            'Medicamentos e insumos' => route('inventario.index'),
            'Lotes y vencimientos' => route('inventario.lotes.index'),
            'Movimientos' => route('inventario.movimientos'),
            'Alertas' => route('inventario.alertas'),
        ],
        request()->routeIs('petshop.*') && $user?->canAccessModule('petshop') => [
            'Productos' => route('petshop.index'),
            'Ventas' => route('petshop.ventas'),
            'Movimientos' => route('petshop.movimientos'),
        ],
        request()->routeIs('compras.*') && $user?->canAccessModule('compras') => [
            'Compras' => route('compras.index'),
            'Proveedores' => route('compras.proveedores'),
        ],
        request()->routeIs('servicios.*', 'paquetes.*') => [
            'Servicios' => $user?->canAccessModule('servicios') ? route('servicios.index') : null,
            'Paquetes' => $user?->canAccessModule('paquetes') ? route('paquetes.index') : null,
            'Suscripciones' => $user?->canAccessModule('paquetes') ? route('paquetes.suscripciones') : null,
        ],
        request()->routeIs('reportes.*') && $user?->canAccessModule('reportes') => [
            'Resumen de reportes' => route('reportes.index'),
            'Vacunaciones' => route('reportes.vacunaciones'),
            'Pacientes atendidos' => route('reportes.pacientes-atendidos'),
            'Ventas del Pet Shop' => $user->canAccessModule('petshop') ? route('petshop.ventas') : null,
        ],
        default => [],
    };
@endphp

@if (count(array_filter($sections)) > 1)
    <x-section-links :links="$sections" :current="request()->routeIs('caja.index') ? url()->current().'#pagos' : url()->current()" label="Secciones del módulo" class="mb-5" />
@endif
