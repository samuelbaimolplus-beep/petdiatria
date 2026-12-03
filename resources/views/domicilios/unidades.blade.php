<x-layout title="Unidades móviles">
    <div class="mx-auto max-w-4xl space-y-4 p-6">
        <a href="{{ route('domicilios.index') }}" class="text-primary-700">Volver a Domicilios</a>
        <h1 class="text-xl font-bold">Unidades móviles <x-cu-marker code="CU22" /></h1>
        @if($puedeEditar)
            <details class="rounded-lg border bg-white p-4">
                <summary class="cursor-pointer font-semibold">Registrar unidad</summary>
                @include('domicilios._unidad-form', ['unidad' => null])
            </details>
        @endif
        @forelse($unidades as $unidad)
            <details class="rounded-lg border bg-white p-4">
                <summary class="cursor-pointer font-semibold">{{ $unidad->placa }} · {{ $unidad->modelo }} · {{ $unidad->estado }}</summary>
                @if($puedeEditar)
                    @include('domicilios._unidad-form')
                @endif
            </details>
        @empty
            <p>Todavía no hay unidades registradas.</p>
        @endforelse
        {{ $unidades->links() }}
    </div>
</x-layout>
