@extends('layouts.app')

@section('title', 'Vehículos · La Petdiatría')

@section('content')
<div class="mx-auto max-w-5xl space-y-6">
    <div class="flex flex-col gap-3 sm:flex-row sm:items-center sm:justify-between">
        <div>
            <a href="{{ route('domicilios.index') }}" class="text-xs font-medium text-primary-600 hover:text-primary-700">← Servicio a Domicilio</a>
            <h1 class="mt-2 text-2xl font-bold tracking-tight text-slate-900">Vehículos</h1>
            <p class="mt-1 text-sm text-slate-500">Registra los vehículos y su estado para asignarlos a los traslados.</p>
        </div>
    </div>

    @if (session('success'))
        <div class="rounded-xl border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</div>
    @endif

    <section class="rounded-2xl border border-slate-200/80 bg-white p-5 shadow-xs">
        <h2 class="text-sm font-bold text-slate-800">Registrar vehículo</h2>
        <form action="{{ route('domicilios.vehiculos.store') }}" method="POST" class="mt-4 grid grid-cols-1 gap-3 sm:grid-cols-4">
            @csrf
            <div>
                <label for="placa" class="mb-1 block text-xs font-semibold text-slate-700">Placa</label>
                <input id="placa" name="placa" value="{{ old('placa') }}" maxlength="20" required class="w-full rounded-xl border border-slate-200 bg-slate-50/50 p-2.5 text-sm text-slate-800 focus-ring">
                @error('placa')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="modelo" class="mb-1 block text-xs font-semibold text-slate-700">Modelo</label>
                <input id="modelo" name="modelo" value="{{ old('modelo') }}" maxlength="100" required class="w-full rounded-xl border border-slate-200 bg-slate-50/50 p-2.5 text-sm text-slate-800 focus-ring">
                @error('modelo')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div>
                <label for="estado" class="mb-1 block text-xs font-semibold text-slate-700">Estado</label>
                <select id="estado" name="estado" required class="w-full rounded-xl border border-slate-200 bg-slate-50/50 p-2.5 text-sm text-slate-800 focus-ring">
                    <option value="ACTIVO">Activo</option>
                    <option value="MANTENIMIENTO">En mantenimiento</option>
                    <option value="INACTIVO">Inactivo</option>
                </select>
                @error('estado')<p class="mt-1 text-xs text-rose-600">{{ $message }}</p>@enderror
            </div>
            <div class="flex items-end">
                <button type="submit" class="w-full rounded-xl bg-primary-600 px-4 py-2.5 text-sm font-semibold text-white shadow-xs transition-colors hover:bg-primary-700">Guardar vehículo</button>
            </div>
        </form>
    </section>

    <section class="overflow-hidden rounded-2xl border border-slate-200/80 bg-white shadow-xs">
        <div class="border-b border-slate-100 px-5 py-4">
            <h2 class="text-sm font-bold text-slate-800">Vehículos registrados</h2>
        </div>
        <div class="divide-y divide-slate-100">
            @forelse ($vehiculos as $vehiculo)
                <form action="{{ route('domicilios.vehiculos.update', $vehiculo) }}" method="POST" class="grid grid-cols-1 items-end gap-3 p-4 sm:grid-cols-[1fr_1.5fr_1fr_auto]">
                    @csrf
                    @method('PUT')
                    <div>
                        <label for="placa-{{ $vehiculo->id_vehiculo }}" class="mb-1 block text-[11px] font-semibold text-slate-500">Placa</label>
                        <input id="placa-{{ $vehiculo->id_vehiculo }}" name="placa" value="{{ $vehiculo->placa }}" maxlength="20" required class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus-ring">
                    </div>
                    <div>
                        <label for="modelo-{{ $vehiculo->id_vehiculo }}" class="mb-1 block text-[11px] font-semibold text-slate-500">Modelo</label>
                        <input id="modelo-{{ $vehiculo->id_vehiculo }}" name="modelo" value="{{ $vehiculo->modelo }}" maxlength="100" required class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus-ring">
                    </div>
                    <div>
                        <label for="estado-{{ $vehiculo->id_vehiculo }}" class="mb-1 block text-[11px] font-semibold text-slate-500">Estado</label>
                        <select id="estado-{{ $vehiculo->id_vehiculo }}" name="estado" required class="w-full rounded-lg border border-slate-200 bg-white px-3 py-2 text-sm text-slate-800 focus-ring">
                            <option value="ACTIVO" @selected($vehiculo->estado === 'ACTIVO')>Activo</option>
                            <option value="MANTENIMIENTO" @selected($vehiculo->estado === 'MANTENIMIENTO')>En mantenimiento</option>
                            <option value="INACTIVO" @selected($vehiculo->estado === 'INACTIVO')>Inactivo</option>
                        </select>
                        <p class="mt-1 text-[11px] text-slate-500">{{ $vehiculo->servicios_activos_count }} servicio(s) sin finalizar</p>
                    </div>
                    <button type="submit" class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-700 transition-colors hover:bg-slate-50">Actualizar</button>
                </form>
            @empty
                <p class="px-5 py-8 text-center text-sm text-slate-500">Todavía no hay vehículos registrados.</p>
            @endforelse
        </div>
    </section>
</div>
@endsection
