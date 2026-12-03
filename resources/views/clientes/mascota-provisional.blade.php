<x-layout title="Alta provisional — La Petdiatría">
<div class="mx-auto max-w-2xl space-y-4 p-6">
    <a href="{{ route('clientes.index') }}" class="text-primary-700">Volver a Clientes y mascotas</a>
    <h1 class="text-xl font-bold">Registrar mascota sin propietario identificado <x-cu-marker code="CU06" /></h1>
    <form method="POST" action="{{ route('mascotas.provisional.store') }}" class="space-y-4 rounded-xl border bg-white p-5">
        @csrf
        <input type="hidden" name="estado" value="ACTIVO">
        @include('clientes._datos-paciente-provisional')
        <button class="rounded-lg bg-primary-600 px-4 py-2 text-white">Registrar mascota</button>
    </form>
    <h2 class="font-bold">Mascotas con propietario pendiente</h2>
    @forelse($pendientes as $pendiente)
        <a href="{{ route('mascotas.show', $pendiente) }}" class="block rounded border bg-white p-3">{{ $pendiente->nombre }} · Ficha #{{ $pendiente->id_paciente }}</a>
    @empty
        <p>Todavía no hay mascotas con propietario pendiente.</p>
    @endforelse
    {{ $pendientes->links() }}
</div>
</x-layout>
