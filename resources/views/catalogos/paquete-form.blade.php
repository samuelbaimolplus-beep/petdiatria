@extends('layouts.app')
@section('title','Paquete de servicios — La Petdiatría')
@section('content')
@php
$paquete=$paquete ?? null;$crear=!$paquete;
$canEdit=\App\Modulos\InventarioProductos\Services\AccesoInventario::esAdmin() && auth()->user()->canAccessModule('paquetes','write');
$seleccion=old('servicios',$paquete?$paquete->detallePaquetes->map(fn($d)=>['id_servicio'=>(string)$d->id_servicio,'cantidad_incluida'=>$d->cantidad_incluida])->values()->all():[['id_servicio'=>'','cantidad_incluida'=>1]]);
@endphp
<div class="catalogo-revision max-w-4xl mx-auto space-y-5">@include('catalogos.mensajes')<a href="{{ route('paquetes.index') }}">← Volver a paquetes</a><h1>{{ $crear?'Registrar paquete':$paquete->nombre }} <x-cu-marker code="CU25" /></h1>
<form method="POST" action="{{ $crear?route('paquetes.store'):route('paquetes.update',$paquete->id_paquete) }}" class="panel space-y-4" x-data="{filas:{{ \Illuminate\Support\Js::from($seleccion) }}}">@csrf @unless($crear)@method('PUT')@endunless
<fieldset @disabled(!$canEdit) class="space-y-4"><div class="grid gap-3 sm:grid-cols-2"><div><label>Nombre *</label><input name="nombre" required maxlength="100" value="{{ old('nombre',$paquete?->nombre) }}"></div><div><label>Costo del paquete (Bs) *</label><input name="precio" type="number" min="0" step="0.01" required value="{{ old('precio',$paquete?->precio) }}"></div><div><label>Estado</label><select name="estado">@foreach(['ACTIVO','INACTIVO'] as $e)<option @selected(old('estado',$paquete?->estado ?? 'ACTIVO')===$e)>{{ $e }}</option>@endforeach</select></div><div><label>Descripción</label><textarea name="descripcion" maxlength="2000">{{ old('descripcion',$paquete?->descripcion) }}</textarea></div></div>
<fieldset class="grid gap-3 sm:grid-cols-2">
    <legend>Condiciones de la promoción <x-cu-marker code="CU25" /></legend>
    <input type="hidden" name="es_promocion" value="0">
    <label><input type="checkbox" name="es_promocion" value="1" @checked(old('es_promocion', $paquete?->es_promocion))> Combo para una sola atención</label>
    <label>Descuento adicional (%) <input type="number" name="descuento_porcentaje" min="0" max="100" step="0.01" value="{{ old('descuento_porcentaje', $paquete?->descuento_porcentaje ?? 0) }}"></label>
    <label>Vigente desde <input type="date" name="vigente_desde" value="{{ old('vigente_desde', $paquete?->vigente_desde?->format('Y-m-d')) }}"></label>
    <label>Vigente hasta <input type="date" name="vigente_hasta" value="{{ old('vigente_hasta', $paquete?->vigente_hasta?->format('Y-m-d')) }}"></label>
    <label>Especie
        <select name="id_especie_promocion">
            <option value="">Todas</option>
            @foreach(\App\Modulos\ClientesMascotas\Models\Especie::orderBy('nombre')->get() as $especie)
                <option value="{{ $especie->id_especie }}" @selected(old('id_especie_promocion', $paquete?->id_especie_promocion) == $especie->id_especie)>{{ $especie->nombre }}</option>
            @endforeach
        </select>
    </label>
</fieldset>
<h2>Servicios y cantidades incluidas</h2><template x-for="(fila,i) in filas" :key="i"><div class="grid gap-3 sm:grid-cols-3"><div><label>Servicio *</label><select :name="'servicios['+i+'][id_servicio]'" x-model="fila.id_servicio" required><option value="">Selecciona</option>@foreach($servicios as $s)<option value="{{ $s->id_servicio }}">{{ $s->nombre }}{{ $s->estado!=='ACTIVO'?' (histórico inactivo)':'' }}</option>@endforeach</select></div><div><label>Asistencias *</label><input type="number" :name="'servicios['+i+'][cantidad_incluida]'" x-model="fila.cantidad_incluida" min="1" max="100000" required></div><button type="button" class="accion secundaria self-end" @click="filas.splice(i,1)">Retirar servicio</button></div></template>
<div class="flex flex-wrap items-center justify-between gap-3"><button type="button" class="accion secundaria" @click="filas.push({id_servicio:'',cantidad_incluida:1})">Añadir servicio</button><strong>Total de asistencias: <span x-text="filas.reduce((n,f)=>n+(Number(f.cantidad_incluida)||0),0)"></span></strong></div>@if($canEdit)<button class="accion">Guardar paquete</button>@endif</fieldset>
</form></div>
@endsection
