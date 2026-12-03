@extends('layouts.app')
@section('title','Producto — La Petdiatría')
@section('content')
@php
$crear=!$producto;$tienda=$modulo==='petshop';$med=$producto?->medicamento;
$accion=$tienda ? ($crear?route('petshop.store'):route('petshop.update',$producto->id_producto)) : ($crear?route('inventario.productos.store'):route('inventario.productos.update',$producto->id_producto));
@endphp
<div class="catalogo-revision max-w-5xl mx-auto space-y-5">
@include('catalogos.mensajes')
<a href="{{ route($tienda?'petshop.index':'inventario.index') }}">← Volver al catálogo</a><h1>{{ $crear?'Registrar':'Editar' }} producto <x-cu-marker :code="$modulo === 'petshop' ? 'CU19' : 'CU12'" /></h1>
<form action="{{ $accion }}" method="POST" class="space-y-5">@csrf @unless($crear)@method('PUT')@endunless
<input type="hidden" name="clave_operacion" value="{{ old('clave_operacion',(string)\Illuminate\Support\Str::uuid()) }}">
<div class="panel grid gap-4 sm:grid-cols-2 lg:grid-cols-3">
<div class="sm:col-span-2"><label for="nombre">Nombre *</label><input id="nombre" name="nombre" maxlength="100" required value="{{ old('nombre',$producto?->nombre) }}"></div>
<div><label for="uso_catalogo">Uso del producto *</label><select id="uso_catalogo" name="uso_catalogo" required><option value="">Selecciona</option>@foreach(['MEDICO'=>'Médico','PETSHOP'=>'Pet Shop','AMBOS'=>'Médico y Pet Shop (misma existencia)'] as $v=>$t)<option value="{{ $v }}" @selected(old('uso_catalogo',$producto?->uso_catalogo ?? ($tienda?'PETSHOP':'MEDICO'))===$v)>{{ $t }}</option>@endforeach</select></div>
<div><label>Tipo *</label><select name="tipo">@foreach(['MEDICAMENTO','INSUMO','HERRAMIENTA','ACCESORIO','PETSHOP'] as $t)<option @selected(old('tipo',$producto?->tipo ?? ($tienda?'PETSHOP':'INSUMO'))===$t)>{{ $t }}</option>@endforeach</select></div>
@foreach(['categoria'=>['Categoría *',50],'marca'=>['Marca',50],'unidad_medida'=>['Unidad de medida *',20],'codigo_barra'=>['Código de barras',100]] as $c=>$f)<div><label for="{{ $c }}">{{ $f[0] }}</label><input id="{{ $c }}" name="{{ $c }}" maxlength="{{ $f[1] }}" @required(in_array($c,['categoria','unidad_medida'])) value="{{ old($c,$producto?->$c) }}"></div>@endforeach
@foreach(['precio_compra'=>'Precio de compra de referencia (Bs)','precio_venta'=>'Precio de venta (Bs) *','stock_minimo'=>'Stock mínimo *'] as $c=>$t)<div><label>{{ $t }}</label><input type="number" name="{{ $c }}" min="0" max="99999999.99" step="0.01" @required($c!=='precio_compra'||($crear&&$tienda)) value="{{ old($c,$producto?->$c ?? ($c==='precio_compra'?'':'0')) }}"></div>@endforeach
<div><label>Estado</label><select name="estado">@foreach(['ACTIVO','INACTIVO'] as $e)<option @selected(old('estado',$producto?->estado ?? 'ACTIVO')===$e)>{{ $e }}</option>@endforeach</select></div>
<div class="flex items-center"><input type="hidden" name="control_lotes" value="0"><label><input type="checkbox" name="control_lotes" value="1" @checked(old('control_lotes',$producto?->control_lotes))> Controlar lotes y vencimientos</label></div>
<div class="sm:col-span-2 lg:col-span-3"><label>Descripción</label><textarea name="descripcion" maxlength="2000">{{ old('descripcion',$producto?->descripcion) }}</textarea></div>
</div>
<div class="panel space-y-3"><h2>Información del medicamento</h2><small>Se utiliza cuando el tipo es MEDICAMENTO. El control de lotes es obligatorio para medicamentos.</small><div class="grid gap-3 sm:grid-cols-2 lg:grid-cols-4">
@foreach(['principio_activo'=>100,'presentacion'=>50,'concentracion'=>null,'unidad_concentracion'=>20] as $c=>$max)<div><label>{{ ucfirst(str_replace('_',' ',$c)) }}</label><input name="{{ $c }}" @if($max)maxlength="{{ $max }}"@else type="number" min="0" step="0.01" @endif value="{{ old($c,$med?->$c) }}"></div>@endforeach
</div></div>
@if($crear)<div class="panel space-y-3"><h2>Existencia inicial opcional</h2><small>Después del registro, las cantidades se cambian mediante movimientos.</small><div class="grid gap-3 sm:grid-cols-3"><div><label>Cantidad</label><input name="stock_inicial" type="number" min="0" step="0.01" value="{{ old('stock_inicial','0') }}"></div><div><label>Número de lote</label><input name="lote_numero" maxlength="50" value="{{ old('lote_numero') }}"></div><div><label>Vencimiento</label><input name="lote_vencimiento" type="date" value="{{ old('lote_vencimiento') }}"></div></div></div>@else<div class="aviso">La existencia no se edita aquí. La unidad no puede cambiar si hay movimientos. Se conserva la información histórica.</div>@endif
<button class="accion">Guardar producto</button>
</form></div>
@endsection
