@extends('layouts.app')
@section('title', 'Sesiones de suscripción')
@section('content')
<div class="catalogo-revision space-y-5">
    @include('catalogos.mensajes')
    <h1>Mis sesiones de suscripción</h1>
    <div class="panel overflow-x-auto">
        <table>
            <thead><tr><th>Mascota</th><th>Servicio</th><th>Horario</th><th>Estado</th><th>Atención</th></tr></thead>
            <tbody>
                @forelse($sesiones ?? [] as $sesion)
                    <tr>
                        <td>{{ $sesion->mascota }}</td>
                        <td>{{ $sesion->servicio }}</td>
                        <td>{{ $sesion->fecha_hora_inicio ?? $sesion->fecha_programada_original }}</td>
                        <td><x-state-badge :value="$sesion->estado" /></td>
                        <td>
                            @if($sesion->id_atencion)
                                <a href="{{ route('atenciones.show', $sesion->id_atencion) }}">Ver atención</a>
                            @elseif($sesion->id_cita && $sesion->estado === 'PROGRAMADA' && auth()->user()->canAccessModule('atenciones', 'write'))
                                <a href="{{ route('atenciones.create', ['cita_id' => $sesion->id_cita, 'tipo' => 'ESTETICA']) }}">Registrar atención</a>
                            @endif
                        </td>
                    </tr>
                @empty
                    <tr><td colspan="5">No tienes sesiones de suscripción asignadas.</td></tr>
                @endforelse
            </tbody>
        </table>
    </div>
    {{ $sesiones?->links() }}
</div>
@endsection
