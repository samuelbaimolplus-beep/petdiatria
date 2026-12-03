<!doctype html>
<html lang="es">
<head>
    <meta charset="UTF-8">
    <title>{{ $titulo }}</title>
    <style>
        body { font: 10px DejaVu Sans, sans-serif; }
        table { width: 100%; border-collapse: collapse; table-layout: fixed; }
        th, td { border: 1px solid #aaa; padding: 4px; overflow-wrap: break-word; }
        th { background: #eee; }
        @if ($institucional ?? false)
            footer { margin-top: 16px; border-top: 1px solid #aaa; padding-top: 6px; }
            @media screen { .reporte-tabla { overflow-x: auto; } }
        @endif
    </style>
</head>
<body>
    @if ($institucional ?? false)
        <header>
            @if ($logo ?? null)<img src="{{ $logo }}" alt="" height="32" style="vertical-align: middle; margin-right: 8px">@endif
            <strong>La Petdiatría</strong> · {{ now()->format('d/m/Y H:i') }}
        </header>
    @endif
    <h1>{{ $titulo }}</h1>
    @if (! empty($criterios))
        <p><strong>Filtros aplicados</strong></p>
        <ul>@foreach ($criterios as $criterio)<li>{{ $criterio }}</li>@endforeach</ul>
    @endif
    <div class="reporte-tabla">
    <table>
        <thead><tr>@foreach($cabecera as $valor)<th>{{ $valor }}</th>@endforeach</tr></thead>
        <tbody>@foreach($filas as $fila)<tr>@foreach($fila as $valor)<td>{{ $valor }}</td>@endforeach</tr>@endforeach</tbody>
    </table>
    </div>
    @if ($institucional ?? false)
        <footer>La Petdiatría · {{ count($filas) }} registros</footer>
    @endif
</body>
</html>
