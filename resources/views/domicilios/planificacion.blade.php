<x-layout title="Itinerario de estética móvil">
    <div class="space-y-4">
        <a href="{{ route('domicilios.planificaciones', ['fecha' => $planificacion->inicio->toDateString()]) }}" class="underline">Volver al calendario</a>
        <h1 class="text-2xl font-bold">Recorrido {{ $planificacion->vehiculo->placa }}</h1>
        <p>{{ $planificacion->inicio->format('d/m/Y H:i') }}–{{ $planificacion->fin->format('H:i') }} · {{ $planificacion->estado }}</p>
        <p>Equipo: {{ $planificacion->integrantes->map(fn ($p) => $p->persona->nombre.' '.$p->persona->apellido1)->join(', ') }}</p>
        <p>Servicios: {{ $planificacion->servicios->pluck('nombre')->join(', ') }}</p>
        @if ($planificacion->inicio_real)<p>Inicio real {{ $planificacion->inicio_real->format('d/m H:i') }} @if($planificacion->fin_real) · Fin real {{ $planificacion->fin_real->format('d/m H:i') }} @endif</p>@endif
        <x-errores-formulario />
        @if ($conflictos)
            <ul role="alert" class="list-disc rounded-lg border border-amber-400 p-4 pl-8">
                @foreach ($conflictos as $error)<li>{{ $error }}</li>@endforeach
            </ul>
        @endif
        @if (($ejecuta || $gestiona) && in_array($planificacion->estado, ['PROGRAMADO', 'EN_CURSO']))
            <form method="post" action="{{ route('domicilios.planificaciones.recorrido', $planificacion) }}" class="flex flex-wrap gap-2">
                @csrf
                @if ($ejecuta && $planificacion->estado === 'PROGRAMADO')<x-button type="submit" name="accion" value="iniciar">Iniciar recorrido</x-button>@endif
                @if ($ejecuta && $planificacion->estado === 'EN_CURSO')<x-button type="submit" name="accion" value="finalizar">Finalizar recorrido</x-button>@endif
                @if ($gestiona && $planificacion->estado === 'PROGRAMADO')<x-button type="submit" variant="secondary" name="accion" value="cancelar">Cancelar recorrido</x-button>@endif
            </form>
        @endif
        <section class="space-y-3">
            <h2 class="text-lg font-semibold">Visitas en orden de atención</h2>
            @forelse ($visitas as $visita)
                @php
                    $cita = $visita->cita;
                    $atencion = $cita->atenciones->firstWhere('estado', '!=', 'CANCELADA');
                    $atender = auth()->user()->hasRole(['SPA', 'VETERINARIO']) && auth()->user()->canAccessModule('atenciones', 'write');
                    $accion = match ($visita->estado) {
                        'PENDIENTE' => ['desplazar', 'Iniciar desplazamiento'],
                        'EN_RUTA' => ['llegar', 'Registrar llegada'],
                        'EN_DOMICILIO' => $atender ? ['atender', 'Iniciar visita estética'] : null,
                        'COMPLETADO' => $visita->salida_real ? null : ['salir', 'Registrar salida'],
                        default => null,
                    };
                @endphp
                <article id="visita-{{ $visita->getKey() }}" class="space-y-2 rounded-xl border p-4 dark:border-slate-700">
                    <h3 class="font-semibold">{{ $cita->fecha_hora_inicio->format('H:i') }}–{{ $cita->fecha_hora_fin->format('H:i') }} · {{ $cita->paciente->nombre }} · {{ $visita->estado }}</h3>
                    <p>{{ $cita->detalleCitas->map(fn ($d) => $d->servicio?->nombre)->join(', ') }} · {{ (int) $cita->fecha_hora_inicio->diffInMinutes($cita->fecha_hora_fin) }} min</p>
                    <p class="break-words">{{ $visita->direccion }} · {{ $visita->referencia }}</p>
                    @if ($visita->direccion)
                        <a class="underline" href="https://www.google.com/maps/search/?api=1&query={{ rawurlencode($visita->direccion) }}" target="_blank" rel="noopener noreferrer">Abrir dirección</a>
                    @endif
                    @if ($visita->incidencia)<p class="break-words text-amber-800 dark:text-amber-300">Incidencia: {{ $visita->incidencia }}</p>@endif
                    @if ($visita->llegada_real || $visita->salida_real)<p class="text-sm">Llegada {{ $visita->llegada_real ?? 'pendiente' }} · Salida {{ $visita->salida_real ?? 'pendiente' }}</p>@endif
                    @if ($ejecuta && $planificacion->estado === 'EN_CURSO')
                        @if ($accion && ! $visita->incidencia)
                            <form action="{{ route('domicilios.planificaciones.visita', [$planificacion, $visita]) }}" method="post">@csrf<x-button type="submit" name="accion" value="{{ $accion[0] }}">{{ $accion[1] }}</x-button></form>
                        @endif
                        @if ($atender && $visita->estado === 'EN_ATENCION' && ! $visita->incidencia)
                            <a class="block font-semibold underline" href="{{ $atencion ? route('atenciones.show', $atencion) : route('atenciones.create', ['cita_id' => $cita->getKey()]) }}">
                                {{ $atencion ? 'Continuar atención' : 'Registrar atención estética' }}
                            </a>
                        @endif
                        @if ($visita->estado !== 'CANCELADO' && ! $visita->salida_real)
                            <details><summary>Reportar incidencia</summary>
                                <form class="flex flex-wrap gap-2" action="{{ route('domicilios.planificaciones.visita', [$planificacion, $visita]) }}" method="post">
                                    @csrf<x-input required name="incidencia" maxlength="500" aria-label="Incidencia" /><x-button type="submit" name="accion" value="incidencia">Enviar a recepción</x-button>
                                </form>
                            </details>
                        @endif
                    @endif
                    @if ($gestiona && in_array($planificacion->estado, ['PROGRAMADO', 'EN_CURSO']))
                        @if ($visita->estado === 'PENDIENTE')
                            <details><summary>Cambiar horario de la visita</summary>
                                <form class="flex flex-wrap gap-2" action="{{ route('domicilios.planificaciones.hora', [$planificacion, $visita]) }}" method="post">
                                    @csrf<x-input required name="inicio" type="datetime-local" aria-label="Nuevo horario" /><x-button type="submit">Reprogramar visita</x-button>
                                </form>
                            </details>
                        @endif
                        @if ($visita->incidencia || in_array($visita->estado, ['PENDIENTE', 'EN_RUTA', 'EN_DOMICILIO']))
                            <details><summary>Resolver o cancelar visita</summary>
                                <form class="flex flex-wrap gap-2" action="{{ route('domicilios.planificaciones.visita', [$planificacion, $visita]) }}" method="post">
                                    @csrf<x-input required name="incidencia" maxlength="500" aria-label="Motivo o resolución" />
                                    @if ($visita->incidencia)<x-button type="submit" name="accion" value="resolver">Resolver incidencia</x-button>@endif
                                    @if (in_array($visita->estado, ['PENDIENTE', 'EN_RUTA', 'EN_DOMICILIO']))<x-button type="submit" variant="secondary" name="accion" value="cancelar">Cancelar visita</x-button>@endif
                                </form>
                            </details>
                        @endif
                    @endif
                </article>
            @empty
                <p>El recorrido aún no tiene visitas.</p>
            @endforelse
        </section>
        @if ($gestiona && in_array($planificacion->estado, ['PROGRAMADO', 'EN_CURSO'])) @include('domicilios._plan-form') @endif
    </div>
</x-layout>
