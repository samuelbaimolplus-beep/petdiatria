@extends('layouts.app')
@section('title','Ficha de lote — La Petdiatría')
@section('content')
<div class="catalogo-revision space-y-5">@include('catalogos.mensajes')
<a href="{{ route('inventario.lotes.index',['ambito'=>$modulo]) }}">← Volver a lotes</a><h1>{{ $producto->nombre }} · Lote {{ $lote->numero_lote }}</h1>
<div class="panel grid gap-4 sm:grid-cols-3"><div><label>Saldo</label>{{ \App\Modulos\CajaPagos\Services\Moneda::decimal(\App\Modulos\InventarioProductos\Services\Existencias::saldo($producto,$lote->id_lote)) }}</div><div><label>Vencimiento</label>{{ $lote->fecha_vencimiento }}</div><div><label>Situación</label>{{ $lote->clasificacionVencimiento() ?? 'Sin alerta' }}</div></div>
@if($canEdit)<form action="{{ route('inventario.lotes.update',$lote->id_lote) }}" method="POST" class="panel grid gap-4 sm:grid-cols-2">@csrf @method('PUT')<input type="hidden" name="id_producto" value="{{ $producto->id_producto }}"><input type="hidden" name="ambito" value="{{ $modulo }}"><div><label>Número *</label><input name="numero_lote" required maxlength="50" value="{{ old('numero_lote',$lote->numero_lote) }}"></div><div><label>Vencimiento *</label><input name="fecha_vencimiento" type="date" required value="{{ old('fecha_vencimiento',$lote->fecha_vencimiento) }}"></div><div><label>Estado</label><select name="estado">@foreach(['ACTIVO','INACTIVO'] as $e)<option @selected(old('estado',$lote->estado)===$e)>{{ $e }}</option>@endforeach</select></div><div><label>Motivo de corrección *</label><textarea name="justificacion" required maxlength="1000">{{ old('justificacion') }}</textarea></div><button class="accion">Guardar corrección</button></form>@endif
<div class="panel"><h2>Historial del lote</h2>@include('catalogos.tabla-movimientos')</div>{{ $movimientos->links() }}
</div>
@endsection
