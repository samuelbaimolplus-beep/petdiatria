@extends('layouts.app')
@section('title','Paquete de servicios — La Petdiatría')
@section('content')
@php
$paquete=$paquete ?? null;$crear=!$paquete;
$canEdit=\App\Modulos\ServiciosEspeciales\Services\AccesoSuscripciones::configuraPaquetes(auth()->user(), 'write');
$seleccion=old('servicios',$paquete?$paquete->detallePaquetes->map(fn($d)=>['id_servicio'=>(string)$d->id_servicio,'cantidad_incluida'=>$d->cantidad_incluida])->values()->all():[['id_servicio'=>'','cantidad_incluida'=>1]]);
$tarifasBanios = $servicios->filter(fn ($s) => $s->es_banio)->mapWithKeys(fn ($s) => [
    $s->getKey() => \App\Modulos\ServiciosEspeciales\Services\PrecioPaqueteBanios::tarifas($s),
]);
$especies = \App\Modulos\ClientesMascotas\Models\Especie::orderBy('nombre')->get();
$crearPlan = $crear && $configuraBanios && (request()->boolean('suscripcion') || old('desde_suscripciones'));
$modalidad = old('tipo_paquete', $paquete?->tipo_paquete);
$descuento = old('descuento_porcentaje', $paquete?->descuento_porcentaje ?? '0');
@endphp
<div class="catalogo-revision max-w-4xl mx-auto space-y-5">@include('catalogos.mensajes')<a href="{{ route('paquetes.index') }}">← Volver a paquetes</a><h1>{{ $crear ? ($crearPlan ? 'Configurar plan de suscripción' : 'Registrar paquete') : $paquete->nombre }} <x-cu-marker code="CU25" /></h1>
<form method="POST" action="{{ $crear?route('paquetes.store'):route('paquetes.update',$paquete->id_paquete) }}" class="panel space-y-4" x-data="configuracionBanios(@js($seleccion), @js($modalidad), @js($descuento), @js($tarifasBanios), @js(\App\Modulos\ServiciosEspeciales\Services\PrecioPaqueteBanios::MODALIDADES))">@csrf @unless($crear)@method('PUT')@endunless
@if($crearPlan)
    <input type="hidden" name="desde_suscripciones" value="1">
@endif
<fieldset @disabled(!$canEdit) class="space-y-4"><div class="grid gap-3 sm:grid-cols-2"><div><label>Nombre *</label><input name="nombre" required maxlength="100" value="{{ old('nombre',$paquete?->nombre) }}"></div><div x-show="!modalidad"><label>Costo del paquete (Bs) *</label><input name="precio" type="number" min="0" step="0.01" :required="!modalidad" :disabled="!!modalidad" value="{{ old('precio',$paquete?->precio) }}"></div><div><label>Estado</label><select name="estado">@foreach(['ACTIVO','INACTIVO'] as $e)<option @selected(old('estado',$paquete?->estado ?? 'ACTIVO')===$e)>{{ $e }}</option>@endforeach</select></div><div><label>Descripción</label><textarea name="descripcion" maxlength="2000">{{ old('descripcion',$paquete?->descripcion) }}</textarea></div></div>
@if($configuraBanios)
<label>Tipo de paquete
    <select name="tipo_paquete" x-model="modalidad" @change="cambiarModalidad()" @if($crearPlan) required @endif>
        @if($crearPlan)
            <option value="">Selecciona una modalidad de baños</option>
        @elseif(!$paquete?->tipo_paquete)
            <option value="">Paquete de servicios</option>
        @endif
        <option value="BANIOS_SEMANAL">Baños semanales · 4 sesiones</option>
        <option value="BANIOS_QUINCENAL">Baños quincenales · 2 sesiones</option>
    </select>
    <small>Los planes semanales y quincenales aparecen en las propuestas cuando incluyen un baño activo.</small>
</label>
@endif
<fieldset class="grid gap-3 sm:grid-cols-2" x-show="!modalidad" :disabled="!!modalidad">
    <legend>Condiciones de la promoción <x-cu-marker code="CU25" /></legend>
    <input type="hidden" name="es_promocion" value="0">
    <label><input type="checkbox" name="es_promocion" value="1" @checked(old('es_promocion', $paquete?->es_promocion))> Combo para una sola atención</label>
    <label>Descuento adicional (%) <input type="number" name="descuento_porcentaje" min="0" max="100" step="0.01" x-model="descuento"></label>
    <label>Vigente desde <input type="date" name="vigente_desde" value="{{ old('vigente_desde', $paquete?->vigente_desde?->format('Y-m-d')) }}"></label>
    <label>Vigente hasta <input type="date" name="vigente_hasta" value="{{ old('vigente_hasta', $paquete?->vigente_hasta?->format('Y-m-d')) }}"></label>
    <label>Especie
        <select name="id_especie_promocion">
            <option value="">Todas</option>
            @foreach($especies as $especie)
                <option value="{{ $especie->id_especie }}" @selected(old('id_especie_promocion', $paquete?->id_especie_promocion) == $especie->id_especie)>{{ $especie->nombre }}</option>
            @endforeach
        </select>
    </label>
</fieldset>
<label x-show="modalidad">Descuento de baños (%)
    <input type="number" name="descuento_porcentaje" x-model="descuento" min="0" max="99.99" step="0.01" :disabled="!modalidad" :required="!!modalidad">
</label>
<div x-show="modalidad" class="rounded-xl bg-slate-50 p-4">
    <h2>Precios referenciales</h2>
    <p x-text="sesiones + ' sesiones'"></p>
    <template x-for="fila in referencias" :key="fila.especie">
        <p>
            <span x-text="(@js($especies->pluck('nombre', 'id_especie')))[fila.especie] ?? 'Tarifa base'"></span>
            <span x-text="' · Bs ' + (fila.precio.unitario / 100).toFixed(2) + ' por baño · Bs ' + (fila.precio.total / 100).toFixed(2) + ' por período'"></span>
        </p>
    </template>
    <p x-show="!referencias.length">Seleccione un baño con tarifa positiva y un descuento válido.</p>
</div>
<h2>Servicios y cantidades incluidas</h2><template x-for="(fila,i) in filas" :key="i"><div class="grid gap-3 sm:grid-cols-3"><div><label>Servicio *</label><select x-buscable="fila.id_servicio" data-buscar-etiqueta="Servicio" :name="'servicios['+i+'][id_servicio]'" x-model="fila.id_servicio" required><option value="">Selecciona</option>@foreach($servicios as $s)<option value="{{ $s->id_servicio }}" :disabled="!!modalidad && @js(!$s->es_banio)" :hidden="!!modalidad && @js(!$s->es_banio)">{{ $s->nombre }}{{ $s->estado!=='ACTIVO'?' (histórico inactivo)':'' }}</option>@endforeach</select></div><div><label>Asistencias *</label><input type="number" :name="'servicios['+i+'][cantidad_incluida]'" x-model="fila.cantidad_incluida" :readonly="!!modalidad" min="1" max="100000" required></div><button type="button" class="accion secundaria self-end" x-show="!modalidad" @click="filas.splice(i,1)">Retirar servicio</button></div></template>
<div class="flex flex-wrap items-center justify-between gap-3"><button type="button" class="accion secundaria" x-show="!modalidad" @click="filas.push({id_servicio:'',cantidad_incluida:1})">Añadir servicio</button><strong>Total de asistencias: <span x-text="filas.reduce((n,f)=>n+(Number(f.cantidad_incluida)||0),0)"></span></strong></div>@if($canEdit)<button class="accion">Guardar paquete</button>@endif</fieldset>
</form></div>
@endsection
