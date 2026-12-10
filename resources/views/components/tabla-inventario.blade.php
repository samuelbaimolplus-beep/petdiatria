@props(['encabezados', 'filas'])
<div class="overflow-x-auto rounded-xl border dark:border-slate-700" tabindex="0" role="region" aria-label="Resultados de inventario">
    <table class="w-full text-left text-sm">
        <thead class="bg-slate-100 dark:bg-slate-800"><tr>
            @foreach ($encabezados as $columna)<th scope="col" class="whitespace-nowrap p-3">{{ $columna }}</th>@endforeach
        </tr></thead>
        <tbody class="divide-y dark:divide-slate-700">
            @forelse ($filas as $fila)
                <tr>@foreach ($fila as $dato)<td class="p-3">{{ $dato }}</td>@endforeach</tr>
            @empty
                <tr><td class="p-4" colspan="{{ count($encabezados) }}">Sin resultados para los filtros seleccionados.</td></tr>
            @endforelse
        </tbody>
    </table>
</div>
