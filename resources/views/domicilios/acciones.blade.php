@if ($solicitud->id_planificacion)
    <a class="font-semibold underline" href="{{ route('domicilios.planificaciones.show', $solicitud->id_planificacion) }}#visita-{{ $solicitud->getKey() }}">Abrir visita en el itinerario</a>
@else
@if(auth()->user()->canAccessModule('servicio_domicilio', 'write'))
    @php($atencionVisita = $solicitud->cita?->atenciones->whereNotNull('estado')->where('estado', '!=', 'CANCELADA')->first())
    @if(auth()->user()->canAccessModule('atenciones'))
        @if($atencionVisita)
            <a href="{{ route('atenciones.show', $atencionVisita->getKey()) }}" data-drawer class="rounded-lg border px-3 py-2 text-xs font-semibold text-primary-700">Ver atención y cierre</a>
        @elseif(in_array($solicitud->estado, ['EN_DOMICILIO', 'EN_ATENCION'], true) && auth()->user()->canAccessModule('atenciones', 'write'))
            <a href="{{ route('atenciones.create', ['cita_id' => $solicitud->id_cita, 'tipo' => 'ESTETICA']) }}" data-modal class="rounded-lg border px-3 py-2 text-xs font-semibold text-primary-700">Registrar atención</a>
        @endif
    @endif
    @foreach($solicitud->accionesDisponibles() as $destino => $etiqueta)
        <form action="{{ route('domicilios.cambiar-estado', $solicitud) }}" method="POST">
            @csrf
            <input type="hidden" name="estado" value="{{ $destino }}">
            <button type="submit" class="rounded-lg border px-3 py-2 text-xs font-semibold {{ $destino === 'CANCELADO' ? 'text-rose-700' : 'text-primary-700' }}">{{ $etiqueta }}</button>
        </form>
    @endforeach
@endif

@endif
