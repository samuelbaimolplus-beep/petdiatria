<x-layout title="Cargos y anticipos">
    <div class="mx-auto max-w-5xl space-y-5 p-6">
        <a href="{{ route('caja.index') }}" class="text-primary-700">Volver a Caja</a>
        <h1 class="text-xl font-bold">Cargos y anticipos <x-cu-marker code="CU16" /> <x-cu-marker code="CU17" /></h1>
        <a href="{{ route('caja.cobro', ['anticipo' => 1]) }}" class="inline-block rounded bg-primary-600 px-4 py-2 text-white">Registrar anticipo</a>
        @if(auth()->user()->canAccessModule('caja', 'write'))
            <details class="rounded-xl border bg-white p-4">
                <summary class="cursor-pointer font-semibold">Agregar cargo</summary>
                @include('caja._cargo-form', ['cargo' => null])
            </details>
        @endif
        <h2 class="font-bold">Cargos registrados</h2>
        @forelse($cargos as $cargo)
            <div class="rounded-xl border bg-white p-4">
                <p class="font-semibold">{{ $cargo->concepto }} · {{ $cargo->cuenta?->propietario?->persona?->nombre }} {{ $cargo->cuenta?->propietario?->persona?->apellido1 }}</p>
                <p class="text-sm">Monto Bs {{ number_format($cargo->monto, 2) }} · Descuento Bs {{ number_format($cargo->descuento ?? 0, 2) }} · Saldo Bs {{ number_format($cargo->saldoCentavos() / 100, 2) }}</p>
                @if($cargo->estado !== 'ANULADO' && $cargo->saldoCentavos() > 0)
                    <a class="mt-2 inline-block text-primary-700" href="{{ route('caja.cobro', ['id_cargo' => $cargo->getKey()]) }}">Cobrar o aplicar anticipo</a>
                @endif
                @if($cargo->estado !== 'ANULADO' && auth()->user()->canAccessModule('caja', 'write') && !$cargo->aplicacionesPago()->whereHas('pago', fn($q) => $q->where('estado', '!=', 'ANULADO')->orWhereNull('estado'))->exists())
                    <details class="mt-2"><summary class="cursor-pointer">Editar cargo</summary>@include('caja._cargo-form')</details>
                @endif
            </div>
        @empty
            <p>Todavía no hay cargos registrados.</p>
        @endforelse
        {{ $cargos->links() }}
        <h2 class="font-bold">Anticipos registrados</h2>
        @forelse($anticipos as $anticipo)
            <p class="rounded border bg-white p-3">Recibo #{{ $anticipo->id_pago }} · {{ $anticipo->cuenta?->propietario?->persona?->nombre }} {{ $anticipo->cuenta?->propietario?->persona?->apellido1 }} · Disponible Bs {{ number_format($anticipo->anticipoDisponibleCentavos() / 100, 2) }}</p>
        @empty
            <p>Todavía no hay anticipos registrados.</p>
        @endforelse
        {{ $anticipos->links() }}
    </div>
</x-layout>
