@props(['ruta', 'parametros' => [], 'reporte' => false, 'etiqueta' => 'Descargar'])

<details class="inline-block text-left print:hidden">
    <summary class="cursor-pointer rounded-lg border border-slate-200 bg-white px-3 py-2 text-xs font-semibold text-slate-700">{{ $etiqueta }}</summary>
    <div class="mt-1 min-w-36 rounded-lg border border-slate-200 bg-white p-1">
        @foreach(($reporte ? \App\Support\Descargas::INFORMES : \App\Support\Descargas::DOCUMENTOS) as $formato => $nombre)
            <a href="{{ route($ruta, array_merge(\Illuminate\Support\Arr::wrap($parametros), ['formato' => $formato])) }}"
                class="block rounded px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-100">{{ $nombre }}</a>
        @endforeach
    </div>
</details>
