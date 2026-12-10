@extends('layouts.app')
@section('title','Detalle de cierre — La Petdiatría')
@section('content')
<style>@media print { aside, header, nav, button { display:none !important; } main { padding:0 !important; } body { background:white !important; } }</style>
<div class="mx-auto max-w-5xl space-y-5"><h1 class="text-2xl font-bold">Cierre de caja #{{ $cierre->id_cierre }}</h1>
@if ($cierre->sesion)
    <p>Apertura por {{ $cierre->sesion->responsable?->nombre_completo }} · Inicial Bs {{ $cierre->sesion->monto_inicial }}</p>
    <p>Diferencia Bs {{ $cierre->diferencia }} @if($cierre->justificacion_diferencia) · {{ $cierre->justificacion_diferencia }} @endif</p>
@else
    <p>Cierre histórico sin apertura explícita.</p>
@endif

<p>Responsable: {{ $cierre->usuario?->persona?->nombre }} {{ $cierre->usuario?->persona?->apellido1 }}</p>
@if($cierre->periodo_desde)<p>Período: {{ $cierre->periodo_desde }} hasta {{ $cierre->periodo_hasta }} (fin excluido). Hora de Bolivia.</p>
<div class="grid gap-4 rounded-xl bg-white p-5 sm:grid-cols-2">@foreach(['total_ingresos'=>'Ingresos','total_egresos'=>'Egresos','total_registrado'=>'Saldo neto','efectivo_esperado'=>'Efectivo esperado','efectivo_contado'=>'Efectivo contado'] as $campo=>$label)<p>{{ $label }}: <strong>Bs {{ number_format((float)$cierre->$campo,2) }}</strong></p>@endforeach</div>
@else<p class="rounded bg-amber-50 p-4">Cierre histórico sin período explícito. Se conservan sus importes originales.</p>@endif
<table class="w-full rounded-xl bg-white text-left"><thead><tr><th class="p-3">Método de pago</th><th class="p-3">Importe</th></tr></thead><tbody>@foreach($metodos as $metodo)<tr><td class="p-3">{{ $metodo->metodo }}</td><td class="p-3">Bs {{ number_format((float)$metodo->total,2) }}</td></tr>@endforeach</tbody></table>
<p>Pagos incluidos: {{ $cierre->pagos->count() }}. Egresos incluidos: {{ $cierre->egresos->count() }}.</p>
@if ($cierre->sesion)
    <details class="rounded-xl border p-3">
        <summary>Movimientos de la sesión</summary>
        @foreach ($cierre->pagos as $pago)
            <p>Pago #{{ $pago->getKey() }} · Bs {{ number_format($pago->monto_total, 2) }} · {{ $pago->estado }}</p>
        @endforeach
        @foreach ($cierre->egresos as $egreso)
            <p>Egreso #{{ $egreso->getKey() }} · {{ $egreso->concepto }} · Bs {{ number_format((float) $egreso->monto, 2) }}</p>
        @endforeach
        @foreach ($cierre->sesion->devoluciones as $devolucion)
            <p>Devolución #{{ $devolucion->getKey() }} · Pago #{{ $devolucion->id_pago }} · Bs {{ number_format((float) $devolucion->monto, 2) }}</p>
        @endforeach
    </details>
@endif
<p>{{ $cierre->observaciones }}</p>
<x-formatos-descarga ruta="caja.cierre.show" :parametros="$cierre->id_cierre" />
<button type="button" onclick="window.print()" class="rounded bg-indigo-600 p-3 text-white print:hidden">Imprimir cierre</button><a href="{{ route('caja.cierre') }}" class="ml-3 print:hidden">Volver a cierres</a>
</div>
@endsection
