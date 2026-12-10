@if (auth()->user()?->canAccessModule('caja') && \App\Modulos\CajaPagos\Services\SesionesCaja::disponible())
    @php($cajaActual = app(\App\Modulos\CajaPagos\Services\SesionesCaja::class)->actual())
    <a href="{{ route('caja.sesion') }}" class="mb-4 block rounded-xl border bg-white p-4 font-medium dark:bg-slate-900">
        {{ $cajaActual ? 'Caja abierta' : 'Caja cerrada' }}
        @if ($cajaActual)
            · {{ $cajaActual->responsable?->nombre_completo }} · {{ $cajaActual->apertura->format('H:i') }} · Inicial Bs {{ $cajaActual->monto_inicial }}
        @endif
    </a>
@endif
