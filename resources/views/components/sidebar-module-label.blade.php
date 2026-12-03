@props(['name', 'destination'])

@php
    // Numeración del listado de CU del PDF adjunto del ciclo 3, pp. 79–80.
    $useCases = match ($destination) {
        'citas.index' => 'CU13, 14, 30, 36',
        'clientes.index' => 'CU05, 06, 07',
        'atenciones.index' => 'CU09, 15, 31, 32, 33, 34, 35',
        'historial.index' => 'CU08, 09, 10',
        'cirugias.index' => 'CU11',
        'profesionales.index' => 'CU27, 28, 29, 30',
        'domicilios.index' => 'CU21, 22',
        'domicilios.unidades.index' => 'CU22',
        'recordatorios.index' => 'CU26',
        'caja.index' => 'CU16, 17, 18, 37',
        'inventario.index' => 'CU12',
        'inventario.lotes.index' => 'CU38',
        'inventario.movimientos' => 'CU40',
        'petshop.index' => 'CU19',
        'petshop.movimientos' => 'CU39',
        'compras.index' => 'CU24',
        'compras.proveedores' => 'CU23',
        'servicios.index' => 'CU20',
        'paquetes.index' => 'CU25',
        'catalogo.especies-razas' => 'CU06',
        'reportes.index', 'reportes.vacunaciones', 'reportes.pacientes-atendidos' => 'CU41',
        'usuarios.index' => 'CU03',
        'usuarios.index:roles' => 'CU04',
        'usuarios.accesos' => 'Apoyo CU01, 02',
        default => null,
    };
@endphp

<span class="flex min-w-0 flex-1 flex-wrap items-baseline justify-between gap-x-2 gap-y-0.5">
    <span>{{ $name }}</span>
    @if ($useCases !== null)
        <small class="rounded bg-slate-100 px-1.5 py-0.5 text-[10px] font-semibold leading-tight text-slate-700 dark:bg-slate-700 dark:text-slate-200">{{ $useCases }}</small>
    @endif
</span>
