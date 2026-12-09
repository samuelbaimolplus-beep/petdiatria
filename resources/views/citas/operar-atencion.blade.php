@php
    $usuarioAtencion = auth()->user();
    $serviciosEsteticos = $cita->detalleCitas->isNotEmpty()
        && $cita->detalleCitas->every(fn ($detalle) => $detalle->servicio?->categoria === 'ESTETICA');
@endphp
@if ($usuarioAtencion->canAccessModule('atenciones'))
    @if ($atencionCita)
        <a href="{{ route('atenciones.show', $atencionCita) }}" class="inline-flex min-h-9 items-center rounded-lg bg-primary-700 px-3 text-xs font-semibold text-white hover:bg-primary-800">
            @include('atenciones.etiqueta-enlace', ['estado' => $atencionCita->estado])
        </a>
    @elseif ($cita->admiteAdmision() && ! $cita->id_sesion_contratada && ! $cita->servicioDomicilio
        && $usuarioAtencion->canAccessModule('atenciones', 'write') && ! $usuarioAtencion->hasRole('ADMIN')
        && ($usuarioAtencion->canWriteClinical() || $serviciosEsteticos))
        <a href="{{ route('atenciones.create', ['cita_id' => $cita->getKey()]) }}" class="inline-flex min-h-9 items-center rounded-lg bg-primary-700 px-3 text-xs font-semibold text-white hover:bg-primary-800">
            Registrar admisión
        </a>
    @endif
@endif
