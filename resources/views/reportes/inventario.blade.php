@use('App\Modulos\Reportes\Services\ReporteInventario')
<x-layout title="Stock bajo y próximos vencimientos">
    <div class="space-y-5">
        <header class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold">Stock bajo y próximos vencimientos</h1>
            <div class="flex gap-2">
                @foreach (['pdf' => 'PDF', 'xlsx' => 'Excel'] as $formato => $texto)
                    <a href="{{ route('reportes.inventario.exportar', ['formato' => $formato] + $filtros) }}" class="rounded-lg border px-3 py-2 text-sm font-semibold">Descargar {{ $texto }}</a>
                @endforeach
            </div>
        </header>
        <form method="get" class="grid gap-3 rounded-xl border bg-white p-4 sm:grid-cols-2 xl:grid-cols-4 dark:border-slate-700 dark:bg-slate-900">
            @foreach ([
                'producto' => ['Producto', $productos->pluck('nombre', 'id_producto'), 'Todos'],
                'categoria' => ['Categoría', $categorias->mapWithKeys(fn ($c) => [$c => $c]), 'Todas'],
                'stock' => ['Estado del stock', ReporteInventario::STOCK, 'Todos'],
                'vencimiento' => ['Estado del vencimiento', ReporteInventario::VENCIMIENTO, 'Todos'],
                'horizonte' => ['Horizonte', collect(ReporteInventario::HORIZONTES)->mapWithKeys(fn ($d) => [$d => $d.' días']), null],
                'seccion' => ['Secciones', ['stock' => 'Stock', 'lotes' => 'Lotes'], 'Ambas'],
            ] as $campo => [$etiqueta, $opciones, $todos])
                <label class="min-w-0 text-sm font-medium">{{ $etiqueta }}
                    <select name="{{ $campo }}" class="mt-1 block w-full rounded-lg border p-2 dark:border-slate-700 dark:bg-slate-900">
                        @if ($todos)<option value="">{{ $todos }}</option>@endif
                        @foreach ($opciones as $valor => $texto)
                            <option value="{{ $valor }}" @selected((string) ($filtros[$campo] ?? ($campo === 'horizonte' ? 30 : '')) === (string) $valor)>{{ $texto }}</option>
                        @endforeach
                    </select>
                </label>
            @endforeach
            <div class="flex items-end gap-3">
                <x-button type="submit">Aplicar filtros</x-button>
                <a href="{{ route('reportes.inventario') }}" class="p-2 text-sm">Limpiar</a>
            </div>
        </form>
        <dl class="grid grid-cols-2 gap-3 lg:grid-cols-4">
            @foreach (['Productos agotados' => $stock->where('estado', 'agotado')->count(), 'Productos con stock bajo' => $stock->where('estado', 'bajo')->count(), 'Lotes por vencer' => $lotes->where('estado', '!=', 'vencido')->count(), 'Lotes vencidos con existencias' => $lotes->where('estado', 'vencido')->count()] as $titulo => $valor)
                <div class="rounded-xl border p-3"><dt class="text-sm">{{ $titulo }}</dt><dd class="text-xl font-bold">{{ $valor }}</dd></div>
            @endforeach
        </dl>
        @if ($verStock)
            <section class="space-y-2" id="stock">
                <h2 class="text-lg font-semibold">Reposición de stock</h2>
                <p class="text-sm">El disponible corresponde a las existencias aptas según el control de lotes.</p>
                <x-tabla-inventario :encabezados="['Código', 'Producto', 'Categoría', 'Disponible', 'Mínimo', 'Faltante', 'Estado']"
                    :filas="$stock->map(fn ($p) => [$p['codigo'], $p['nombre'], $p['categoria'], $p['disponible'], $p['minimo'], $p['faltante'], ReporteInventario::STOCK[$p['estado']]])" />
            </section>
        @endif
        @if ($verLotes)
            <section class="space-y-2" id="lotes">
                <h2 class="text-lg font-semibold">Vencimientos por lote</h2>
                <p class="text-sm">La cantidad por lote es su saldo físico. Incluye existencias vencidas pendientes de retirar.</p>
                <x-tabla-inventario :encabezados="['Código', 'Producto', 'Categoría', 'Lote', 'Cantidad', 'Vencimiento', 'Días', 'Estado']"
                    :filas="$lotes->map(fn ($l) => [$l['codigo'], $l['nombre'], $l['categoria'], $l['numero_lote'], $l['disponible'], $l['fecha'], $l['dias'], ReporteInventario::VENCIMIENTO[$l['estado']]])" />
            </section>
        @endif
    </div>
</x-layout>
