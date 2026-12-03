@extends('layouts.app')
@section('title','Cierre por período — La Petdiatría')
@section('content')
<div class="mx-auto max-w-5xl space-y-5"><h1 class="text-2xl font-bold">Arqueo y cierre de caja <x-cu-marker code="CU18" /></h1>
<p>Selecciona un día o turno. El inicio se incluye y el fin se excluye. Todas las horas corresponden a Bolivia.</p>
@if($errors->any())<div role="alert" class="rounded bg-rose-50 p-4 text-rose-800">{{ $errors->first() }}</div>@endif
<form method="GET" action="{{ route('caja.cierre') }}" class="grid gap-4 rounded-xl bg-white p-5 sm:grid-cols-3">
<label>Desde<input required type="datetime-local" step="1" name="desde" value="{{ $desde }}" class="block w-full rounded border p-2"></label>
<label>Hasta<input required type="datetime-local" step="1" name="hasta" value="{{ $hasta }}" class="block w-full rounded border p-2"></label><button class="rounded bg-indigo-600 p-2 text-white">Revisar período</button></form>
@if($resumen)
<section class="space-y-4 rounded-xl bg-white p-5"><h2 class="font-bold">Movimientos pendientes del período</h2>
<p>{{ $resumen['pagos']->count() }} pagos y {{ $resumen['egresos']->count() }} egresos.</p>
<table class="w-full text-left"><thead><tr><th>Método</th><th>Ingresos</th></tr></thead><tbody>@foreach($resumen['metodos'] as $metodo)<tr><td>{{ $metodo['metodo'] }}</td><td>Bs {{ number_format($metodo['centavos']/100,2) }}</td></tr>@endforeach</tbody></table>
<p>Ingresos: <strong>Bs {{ number_format($resumen['ingresos']/100,2) }}</strong></p><p>Egresos: Bs {{ number_format($resumen['salidas']/100,2) }}</p>
<p>Saldo neto: Bs {{ number_format(($resumen['ingresos']-$resumen['salidas'])/100,2) }}</p><p>Efectivo esperado: <strong>Bs {{ number_format(($resumen['efectivo']-$resumen['salidas'])/100,2) }}</strong></p>
<details><summary>Consultar movimientos incluidos</summary>@foreach($resumen['pagos'] as $pago)<p>Recibo #{{ $pago->id_pago }} — {{ $pago->fecha_hora }} — Bs {{ number_format($pago->monto_total,2) }}</p>@endforeach @foreach($resumen['egresos'] as $egreso)<p>Egreso #{{ $egreso->id_egreso }} — {{ $egreso->concepto }} — Bs {{ number_format((float)$egreso->monto,2) }}</p>@endforeach</details>
<form method="POST" action="{{ route('caja.cierre.store') }}" class="space-y-4" onsubmit="return confirm('¿Confirmar el cierre de este período? Los movimientos quedarán consolidados.');">@csrf
<input type="hidden" name="desde" value="{{ $resumen['desde']->toDateTimeString() }}"><input type="hidden" name="hasta" value="{{ $resumen['hasta']->toDateTimeString() }}"><input type="hidden" name="huella" value="{{ $resumen['huella'] }}">
<label class="block">Efectivo contado (Bs)<input required type="number" name="efectivo_contado" min="0" step="0.01" value="{{ old('efectivo_contado') }}" class="block rounded border p-2"></label>
<p class="text-sm text-slate-600">No incluyas QR, transferencias o PayPal en el efectivo físico. Si hay diferencias, revisa los movimientos antes de cerrar.</p>
<label class="block">Observaciones<textarea name="observaciones" maxlength="500" class="block w-full rounded border p-2">{{ old('observaciones') }}</textarea></label>
<button class="rounded bg-indigo-600 p-3 text-white" @disabled($resumen['pagos']->isEmpty() && $resumen['egresos']->isEmpty())>Confirmar cierre <x-cu-marker code="CU18" /></button></form></section>
@endif
<section class="rounded-xl bg-white p-5"><h2 class="font-bold">Historial de cierres</h2>@foreach($cierres as $cierre)<p class="border-b p-3"><a class="text-indigo-700" href="{{ route('caja.cierre.show',$cierre->id_cierre) }}">Cierre #{{ $cierre->id_cierre }}</a> — {{ $cierre->fecha_hora_cierre }} — Bs {{ number_format((float)$cierre->total_registrado,2) }} @if(!$cierre->periodo_desde)(histórico)@endif</p>@endforeach {{ $cierres->links() }}</section>
<a href="{{ route('caja.index') }}">Volver a caja</a></div>
@endsection
