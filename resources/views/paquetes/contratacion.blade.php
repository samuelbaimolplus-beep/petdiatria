@extends('layouts.app')
@section('title', 'Contratación de suscripción')
@section('content')
<div class="catalogo-revision pet-page-shell mx-auto max-w-5xl space-y-5">
    @include('catalogos.mensajes')
    <a href="{{ route('paquetes.suscripciones') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-primary-700 dark:text-primary-300"><i data-lucide="arrow-left" class="size-4"></i>Volver a suscripciones</a>
    <div>
        <p class="text-xs font-bold uppercase tracking-wider text-primary-600">Suscripción contratada</p>
        <h1 class="mt-1 text-2xl font-bold text-slate-900 dark:text-slate-100">{{ $suscripcion->paciente->nombre }}</h1>
    </div>
    <section class="panel grid gap-3 rounded-xl border border-slate-200 p-4 shadow-soft dark:border-slate-800 dark:bg-slate-900 sm:grid-cols-3">
        <div><p class="text-xs text-slate-500">Estado</p><p class="mt-1 font-bold text-slate-900 dark:text-slate-100">{{ $suscripcion->estado }}</p></div>
        <div><p class="text-xs text-slate-500">Precio</p><p class="mt-1 font-bold text-slate-900 dark:text-slate-100">Bs {{ $suscripcion->precio_final }} <span class="text-xs font-normal text-slate-500">({{ $suscripcion->precio_manual ? 'manual' : 'automático' }})</span></p></div>
        <div><p class="text-xs text-slate-500">Vigencia</p><p class="mt-1 text-sm font-semibold text-slate-900 dark:text-slate-100">{{ $suscripcion->fecha_inicio }} al {{ $suscripcion->fecha_fin }}</p></div>
    </section>
    <section class="panel space-y-3">
        <h2 class="border-b border-slate-100 pb-3 text-sm font-bold text-slate-900 dark:border-slate-800 dark:text-slate-100">Sesiones</h2>
        <ol class="space-y-3">
            @foreach($sesiones as $sesion)
                <li class="rounded-xl border border-slate-200 p-4 space-y-3 dark:border-slate-800">
                    <div class="flex flex-wrap items-start justify-between gap-2">
                        <div><p class="font-bold text-slate-900 dark:text-slate-100">{{ $sesion->nombre }}</p><p class="text-xs text-slate-500">{{ $sesion->fecha_programada_original }}</p></div>
                        <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-700 dark:bg-slate-800 dark:text-slate-300">{{ $sesion->estado }}</span>
                    </div>
                    <p class="text-sm text-slate-600 dark:text-slate-300">Profesional: <span class="font-semibold">{{ trim($sesion->profesional_nombre.' '.$sesion->profesional_apellido) ?: 'Por asignar' }}</span></p>
                    @if($suscripcion->estado === 'PENDIENTE_PAGO')
                        <form class="space-y-2" method="POST" action="{{ route('paquetes.suscripciones.asignar-profesional', [$suscripcion, $sesion->id_sesion]) }}">
                            @csrf
                            <label>Profesional de la sesión {{ $sesion->numero_sesion }}
                                <select x-buscable data-buscar-etiqueta="Profesional" name="id_profesional">
                                    <option value="">Asignar automáticamente</option>
                                    @foreach($profesionales as $profesional)
                                        @if($profesional->servicios->contains($sesion->id_servicio))
                                            <option value="{{ $profesional->getKey() }}" @selected($profesional->getKey() == $sesion->id_profesional_propuesto)>{{ $profesional->persona?->nombre }} {{ $profesional->persona?->apellido1 }}</option>
                                        @endif
                                    @endforeach
                                </select>
                            </label>
                            <button class="accion secundaria">Actualizar profesional</button>
                        </form>
                    @endif
                    @if($sesion->id_cita && $sesion->fecha_hora_inicio !== $sesion->fecha_programada_original)
                        <p>Cita vigente {{ $sesion->fecha_hora_inicio }}</p>
                    @endif
                    @if($sesion->estado === 'PENDIENTE_REPROGRAMACION')
                        <p>Responsabilidad {{ $sesion->responsabilidad ?? 'Por determinar' }}.
                            @if($sesion->limite_recuperacion) Recuperable hasta {{ $sesion->limite_recuperacion }}. @endif
                        </p>
                        @if($suscripcion->fecha_pago && $sesion->responsabilidad && (!$sesion->limite_recuperacion || $sesion->limite_recuperacion >= now()->toDateString()))
                            <form class="space-y-2" method="POST" action="{{ route('paquetes.suscripciones.recuperar', [$suscripcion, $sesion->id_sesion]) }}">
                                @csrf
                                <label>Horario de recuperación <input type="datetime-local" name="inicio" required></label>
                                <label>Profesional
                                    <select x-buscable data-buscar-etiqueta="Profesional" name="id_profesional">
                                        <option value="">Asignar automáticamente</option>
                                        @foreach($profesionales as $profesional)
                                            @if($profesional->servicios->contains($sesion->id_servicio))
                                                <option value="{{ $profesional->getKey() }}">{{ $profesional->persona?->nombre }} {{ $profesional->persona?->apellido1 }}</option>
                                            @endif
                                        @endforeach
                                    </select>
                                </label>
                                <button class="accion secundaria">Programar recuperación</button>
                            </form>
                        @endif
                    @endif
                </li>
            @endforeach
        </ol>
        @if($suscripcion->estado === 'PENDIENTE_PAGO')
            <a class="accion secundaria" href="{{ route('paquetes.suscripciones', ['replanificar' => $suscripcion->getKey()]) }}">Preparar propuesta con otras fechas</a>
        @endif
        @if($contrato || $suscripcion->estado === 'PENDIENTE_PAGO')
            <form action="{{ route('paquetes.suscripciones.contrato', $suscripcion) }}" method="POST">
                @csrf
                <button class="accion secundaria">{{ $contrato ? 'Descargar contrato' : 'Generar contrato para firma' }}</button>
            </form>
        @endif
    </section>
    @if($contrato)
        <section class="panel space-y-3">
            <h2>Contrato firmado</h2>
            @if($contrato->archivo_firmado)
                <a class="accion secundaria" href="{{ route('paquetes.suscripciones.firmado', $suscripcion) }}">Descargar copia firmada</a>
            @endif
            <form class="space-y-2" method="POST" enctype="multipart/form-data" action="{{ route('paquetes.suscripciones.firmado.adjuntar', $suscripcion) }}">
                @csrf
                <label>Copia firmada en PDF, JPG o PNG <input type="file" name="archivo" accept=".pdf,.jpg,.jpeg,.png" required></label>
                <button class="accion secundaria">{{ $contrato->archivo_firmado ? 'Adjuntar nueva copia' : 'Adjuntar contrato firmado' }}</button>
            </form>
        </section>
    @endif
    @if($suscripcion->fecha_pago)
        <form class="panel space-y-3" method="POST" action="{{ route('paquetes.suscripciones.renovacion-automatica', $suscripcion) }}">
            @csrf
            <h2>Renovación automática</h2>
            <input type="hidden" name="autorizada" value="0">
            <label><input type="checkbox" name="autorizada" value="1" @checked($suscripcion->renovacion_automatica)> El propietario autoriza preparar una propuesta para el siguiente período</label>
            <button class="accion">Guardar preferencia</button>
        </form>
    @endif
    @if($suscripcion->estado === 'PENDIENTE_PAGO' && ($contrato || old('firma')))
        <form class="panel space-y-4" method="POST" action="{{ route('paquetes.suscripciones.confirmar', $suscripcion) }}"
            x-data="{ emitido: @js((bool) $contrato), medios: @js(old('medios', [['id_metodo_pago' => '', 'monto' => $suscripcion->precio_final]])) }">
            @csrf
            <h2>Confirmar contratación</h2>
            <label class="block"><input type="checkbox" name="firma" value="1" required @checked(old('firma'))> El propietario firmó el contrato físico</label>
            <label class="block">ID de la persona que realizó el pago
                <input type="number" name="id_persona_pagador" min="1" required value="{{ old('id_persona_pagador', $suscripcion->id_propietario) }}">
            </label>
            <template x-for="(medio, i) in medios" :key="i">
                <div class="grid grid-cols-2 gap-3">
                    <label>Medio de pago
                        <select :name="'medios[' + i + '][id_metodo_pago]'" x-model="medio.id_metodo_pago" required>
                            <option value="">Seleccione</option>
                            @foreach($metodos as $metodo)
                                <option value="{{ $metodo->getKey() }}">{{ $metodo->nombre }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label>Importe (Bs)
                        <input type="number" :name="'medios[' + i + '][monto]'" x-model="medio.monto" min="0.01" step="0.01" required>
                    </label>
                    <button class="accion secundaria" type="button" x-show="medios.length > 1" @click="medios.splice(i, 1)">Quitar medio</button>
                </div>
            </template>
            <button type="button" class="accion secundaria" x-show="medios.length < 10" @click="medios.push({ id_metodo_pago: '', monto: '' })">Añadir medio</button>
            <button type="submit" class="accion" :disabled="!emitido">Registrar pago y confirmar reservas</button>
        </form>
    @elseif($suscripcion->estado === 'PENDIENTE_PAGO')
        <a href="{{ route('paquetes.suscripciones.show', $suscripcion) }}" class="accion secundaria">Actualizar después de generar el contrato</a>
    @endif
    @if($suscripcion->estado === 'PENDIENTE_PAGO')
        <form class="panel space-y-3" method="POST" action="{{ route('paquetes.suscripciones.descartar', $suscripcion) }}">
            @csrf
            <h2>Descartar propuesta impaga</h2>
            <label>Motivo <textarea name="motivo" maxlength="2000" required>{{ old('motivo') }}</textarea></label>
            <button class="accion secundaria">Descartar propuesta</button>
        </form>
    @elseif($suscripcion->estado === 'DESCARTADA')
        <p>Motivo del descarte {{ $suscripcion->motivo_descarte }}</p>
    @endif
</div>
@endsection
