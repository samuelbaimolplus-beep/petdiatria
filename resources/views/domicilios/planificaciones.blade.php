<x-layout title="Planificación de estética móvil">
    <div class="space-y-4">
        <h1 class="text-2xl font-bold">{{ $gestiona ? 'Planificación de estética móvil' : 'Mis recorridos de estética móvil' }}</h1>
        <x-errores-formulario />
        <form class="flex flex-wrap items-end gap-3" method="get">
            <label>Semana de <x-input name="fecha" type="date" :value="$dia->toDateString()" /></label>
            <x-button type="submit">Ver semana</x-button>
            <a href="{{ route('domicilios.planificaciones', ['fecha' => $dia->copy()->subWeek()->toDateString()]) }}" class="rounded-lg border p-2">Anterior</a>
            <a href="{{ route('domicilios.planificaciones', ['fecha' => $dia->copy()->addWeek()->toDateString()]) }}" class="rounded-lg border p-2">Siguiente</a>
            <a href="{{ route('domicilios.index') }}" class="rounded-lg border p-2">Ver visitas</a>
        </form>
        <div class="grid grid-cols-1 gap-2 sm:grid-cols-2 xl:grid-cols-7">
            @foreach (range(0, 6) as $offset)
                @php($fecha = $lunes->copy()->addDays($offset))
                <section class="min-w-0 space-y-2 rounded-xl border p-3 dark:border-slate-700">
                    <h2 class="font-semibold capitalize">{{ $fecha->translatedFormat('D d/m') }}</h2>
                    @forelse ($planes->filter(fn ($p) => $p->inicio->isSameDay($fecha)) as $p)
                        <a href="{{ route('domicilios.planificaciones.show', $p) }}" class="block rounded-lg bg-slate-100 p-2 text-sm dark:bg-slate-800">
                            {{ $p->inicio->format('H:i') }}–{{ $p->fin->format('H:i') }} · {{ $p->vehiculo->placa }}
                            <span class="block">{{ $p->estado }}</span>
                        </a>
                    @empty
                        <p class="text-sm">Sin recorridos</p>
                    @endforelse
                </section>
            @endforeach
        </div>
        @if ($gestiona) @include('domicilios._plan-form') @endif
    </div>
</x-layout>
