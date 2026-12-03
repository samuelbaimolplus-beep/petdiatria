@extends('layouts.app')
@section('title','Servicio — La Petdiatría')
@section('content')
@php
$servicio=$servicio ?? null;$crear=!$servicio;$canEdit=\App\Modulos\InventarioProductos\Services\AccesoInventario::esAdmin() && auth()->user()->canAccessModule('servicios','write');
@endphp
<div class="catalogo-revision max-w-5xl mx-auto space-y-5">@include('catalogos.mensajes')<a href="{{ route('servicios.index') }}">← Volver a servicios</a><h1>{{ $crear?'Registrar servicio':$servicio->nombre }} <x-cu-marker code="CU20" /></h1>
@if($canEdit)<form class="panel grid gap-3 sm:grid-cols-2" action="{{ $crear?route('servicios.store'):route('servicios.update',$servicio->id_servicio) }}" method="POST">@csrf @unless($crear)@method('PUT')@endunless
<div><label>Nombre *</label><input name="nombre" maxlength="100" required value="{{ old('nombre',$servicio?->nombre) }}"></div><div><label>Categoría *</label><select name="categoria">@foreach(['VETERINARIA','ESTETICA','CIRUGIA','LABORATORIO','OTRO'] as $c)<option @selected(old('categoria',$servicio?->categoria)===$c)>{{ $c }}</option>@endforeach</select></div>
<div><label>Precio base (Bs) *</label><input type="number" name="precio_base" min="0" step="0.01" required value="{{ old('precio_base',$servicio?->precio_base) }}"></div><div><label>Estado</label><select name="estado">@foreach(['ACTIVO','INACTIVO'] as $e)<option @selected(old('estado',$servicio?->estado ?? 'ACTIVO')===$e)>{{ $e }}</option>@endforeach</select></div><div><label>Descripción</label><textarea name="descripcion" maxlength="2000">{{ old('descripcion',$servicio?->descripcion) }}</textarea></div><div><label>Observaciones</label><textarea name="observaciones" maxlength="2000">{{ old('observaciones',$servicio?->observaciones) }}</textarea></div><div><input type="hidden" name="disponible_domicilio" value="0"><label><input type="checkbox" name="disponible_domicilio" value="1" @checked(old('disponible_domicilio',$servicio?->disponible_domicilio))> Disponible a domicilio</label></div>
@if($crear)<div class="sm:col-span-2 grid gap-3 sm:grid-cols-2"><div><label>Especie de la duración inicial *</label><select name="id_especie_defecto" required><option value="">Selecciona</option>@foreach($especies as $e)<option value="{{ $e->id_especie }}" @selected(old('id_especie_defecto')==$e->id_especie)>{{ $e->nombre }}</option>@endforeach</select></div><div><label>Duración inicial (minutos) *</label><input name="duracion_minutos_defecto" type="number" min="5" max="480" required value="{{ old('duracion_minutos_defecto') }}"></div></div>@endif
<button class="accion">Guardar servicio</button></form>@else<div class="panel">Precio base: Bs {{ number_format($servicio?->precio_base,2) }} · {{ $servicio?->estado }}</div>@endif
@if(!$crear)
<section class="panel space-y-3">
    <h2>Tarifas por especie <x-cu-marker code="CU20" /></h2>
    @if($canEdit)<p>Deja vacía una tarifa para usar el precio base.</p>@endif
    @foreach($especies as $especie)
        @php($tarifa = $servicio->tarifasEspecie->firstWhere('id_especie', $especie->id_especie)?->precio)
        @if($canEdit)
            <form action="{{ route('servicios.tarifas.update', [$servicio, $especie]) }}" method="POST" class="flex flex-wrap items-end gap-3">
                @csrf
                @method('PUT')
                <label>{{ $especie->nombre }} (Bs) <input name="precio" type="number" step="0.01" min="0" value="{{ $tarifa }}"></label>
                <button class="accion secundaria">Guardar tarifa</button>
            </form>
        @else
            <p>{{ $especie->nombre }} · Bs {{ number_format($tarifa ?? $servicio->precio_base, 2) }}</p>
        @endif
    @endforeach
</section>
@endif
@unless($crear)<h2>Duración por especie y características del paciente</h2>@if($servicio->tiemposEstimados->isEmpty())<div class="aviso">Falta configurar la duración. Este servicio no se puede agendar hasta completar una regla aplicable.</div>@endif
@foreach($servicio->tiemposEstimados as $regla)@if($canEdit)@include('catalogos.regla-form',['regla'=>$regla])<form method="POST" action="{{ route('servicios.tiempos.delete',$regla->id_tiempo_estimado) }}">@csrf @method('DELETE')<button class="accion secundaria">Retirar esta regla</button></form>@else<div class="panel">{{ $regla->especie?->nombre }} · {{ $regla->duracion_minutos }} minutos</div>@endif @endforeach
@if($canEdit)@include('catalogos.regla-form',['regla'=>null])@endif @endunless
</div>
@endsection
