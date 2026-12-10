@extends('layouts.app')
@section('title', 'Dashboard — La Petdiatría')

@section('content')
    @if (auth()->user()->canAccessModule('servicio_domicilio') && \App\Modulos\ServiciosEspeciales\Services\PlanificarDomicilio::habilitado())
        <a href="{{ route('domicilios.planificaciones') }}" class="mb-4 inline-flex min-h-11 items-center rounded-lg border px-3 font-semibold">Planificación y recorridos de estética móvil</a>
    @endif

    <x-estado-sesion-caja />

<div class="pet-page-shell space-y-6">
    <header class="flex flex-wrap items-baseline justify-between gap-2">
        <h1 class="text-2xl font-bold text-slate-900 dark:text-white">Dashboard</h1>
        <span class="text-sm text-slate-600 dark:text-slate-300">{{ ucfirst(mb_strtolower(str_replace('_', ' ', $rol))) }}</span>
    </header>

    @if ($shortcuts)
        <section aria-labelledby="accesos-rapidos">
            <h2 id="accesos-rapidos" class="mb-3 font-semibold text-slate-900 dark:text-white">Accesos rápidos</h2>
            <div class="grid gap-2 min-[380px]:grid-cols-2 xl:grid-cols-4">
                @foreach ($shortcuts as $route => $link)
                    <a href="{{ route($route) }}" class="focus-ring flex min-h-11 items-center gap-2 rounded-xl border border-slate-200 bg-white px-3 py-2 text-sm font-semibold text-slate-800 hover:border-primary-500 dark:border-slate-700 dark:bg-slate-900 dark:text-slate-200">
                        <i data-lucide="{{ $link['icon'] }}" class="size-4 shrink-0 text-primary-700 dark:text-primary-300" aria-hidden="true"></i>
                        <span>{{ $link['label'] }}</span>
                    </a>
                @endforeach
            </div>
        </section>
    @endif

    @if ($indicadores)
        <section aria-label="Indicadores" class="grid grid-cols-2 gap-3 sm:gap-4 xl:grid-cols-4">
            @foreach ($indicadores as [$titulo, $cantidad, $url, $icono])
                <a href="{{ $url }}" class="focus-ring min-w-0 rounded-xl border border-slate-200 bg-white p-3 shadow-card hover:border-primary-500 sm:p-4 dark:border-slate-700 dark:bg-slate-900 dark:hover:border-primary-400">
                    <i data-lucide="{{ $icono }}" class="size-5 text-primary-700 dark:text-primary-300" aria-hidden="true"></i>
                    <p class="mt-2 text-xl font-bold text-slate-900 dark:text-white">{{ $cantidad }}</p>
                    <p class="mt-1 text-sm text-slate-600 dark:text-slate-300">{{ $titulo }}</p>
                </a>
            @endforeach
        </section>
    @endif

    <div class="grid min-w-0 gap-4 xl:grid-cols-2">
        @foreach ($atenciones as [$titulo, $filas, $url])
            <section class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold text-slate-900 dark:text-white">{{ $titulo }}</h2>
                    <a href="{{ $url }}" class="text-sm font-semibold text-primary-700 dark:text-primary-300">Ver listado</a>
                </div>
                @forelse ($filas as $atencion)
                    <div class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 pt-3 dark:border-slate-700">
                        <span class="break-words text-sm text-slate-700 dark:text-slate-200">{{ $atencion->paciente?->nombre ?? 'Paciente' }}</span>
                        <a href="{{ route('atenciones.show', $atencion) }}" class="focus-ring rounded-lg px-2 py-2 text-sm font-semibold text-primary-700 dark:text-primary-300">Abrir atención</a>
                    </div>
                @empty
                    <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">Sin registros.</p>
                @endforelse
            </section>
        @endforeach

        @if ($ultimosClientes->isNotEmpty())
            <section class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                <h2 class="font-semibold text-slate-900 dark:text-white">Propietarios recientes</h2>
                @foreach ($ultimosClientes as $cliente)
                    <a href="{{ route('clientes.show', $cliente) }}" class="mt-3 block border-t border-slate-200 py-2 text-sm font-semibold text-primary-700 dark:border-slate-700 dark:text-primary-300">
                        {{ $cliente->persona?->nombre }} {{ $cliente->persona?->apellido1 }}
                    </a>
                @endforeach
            </section>
        @endif

        @if (auth()->user()->canAccessModule('citas'))
            <section class="min-w-0 rounded-xl border border-slate-200 bg-white p-4 dark:border-slate-700 dark:bg-slate-900">
                <div class="flex flex-wrap items-center justify-between gap-2">
                    <h2 class="font-semibold text-slate-900 dark:text-white">Agenda de hoy</h2>
                    <a href="{{ route('citas.index') }}" class="text-sm font-semibold text-primary-700 dark:text-primary-300">Abrir agenda</a>
                </div>
                @forelse ($citas as $cita)
                    <a href="{{ route('citas.index', ['fecha' => $cita->fecha_hora_inicio->toDateString(), 'cita' => $cita->getKey()]) }}#cita-{{ $cita->getKey() }}" class="mt-3 flex flex-wrap items-center justify-between gap-2 border-t border-slate-200 py-2 text-sm text-slate-700 hover:text-primary-700 dark:border-slate-700 dark:text-slate-200">
                        <span>{{ $cita->fecha_hora_inicio->format('H:i') }} · {{ $cita->paciente?->nombre ?? 'Paciente' }}</span>
                        <x-state-badge :status="$cita->estado" />
                    </a>
                @empty
                    <p class="mt-3 text-sm text-slate-500 dark:text-slate-400">Sin citas programadas.</p>
                @endforelse
            </section>
        @endif
    </div>
</div>
@endsection
