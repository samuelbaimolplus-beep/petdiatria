@extends('layouts.app')
@section('title', 'Contratación de suscripción')
@section('content')
<div class="catalogo-revision max-w-3xl mx-auto space-y-5">
    @include('catalogos.mensajes')
    <a href="{{ route('paquetes.suscripciones') }}">Volver a suscripciones</a>
    <h1>Suscripción de {{ $suscripcion->paciente->nombre }}</h1>
    <section class="panel space-y-3">
        <p>{{ $suscripcion->estado }} · Bs {{ $suscripcion->precio_final }} ({{ $suscripcion->precio_manual ? 'manual' : 'automático' }})</p>
        <p>Vigencia del {{ $suscripcion->fecha_inicio }} al {{ $suscripcion->fecha_fin }}</p>
        <ol class="list-decimal pl-6">
            @foreach($sesiones as $sesion)
                <li class="space-y-2">
                    <span>{{ $sesion->nombre }} · {{ $sesion->fecha_programada_original }} · {{ $sesion->estado }}</span>
                    <p>Profesional {{ trim($sesion->profesional_nombre.' '.$sesion->profesional_apellido) ?: 'Por asignar' }}</p>
                    @if($suscripcion->estado === 'PENDIENTE_PAGO')
                        <form class="space-y-2" method="POST" action="{{ route('paquetes.suscripciones.asignar-profesional', [$suscripcion, $sesion->id_sesion]) }}">
                            @csrf
                            <label>Profesional de la sesión {{ $sesion->numero_sesion }}
                                <select name="id_profesional">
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
                                    <select name="id_profesional">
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
