<x-layout title="Registrar mascota">
    <div class="mx-auto max-w-lg space-y-4">
        <a href="{{ route('portal.index') }}" class="font-semibold text-primary-700 dark:text-primary-300">Volver a mis mascotas</a>
        <h1 class="text-2xl font-bold">Registrar mi mascota</h1>
        <x-errores-formulario />
        <form method="POST" action="{{ route('portal.mascotas.registrar') }}" class="space-y-4 rounded-xl border bg-white p-5 dark:border-slate-700 dark:bg-slate-900">
            @csrf
            <x-field label="Nombre" required><x-input name="nombre" value="{{ old('nombre') }}" maxlength="50" required /></x-field>
            <label class="block text-sm font-semibold">Especie y raza
                <select x-buscable data-buscar-etiqueta="Raza" name="id_raza" required class="mt-1 block w-full rounded-lg border p-2">
                    <option value="">Selecciona la raza</option>
                    @foreach ($especies as $especie)
                        <optgroup label="{{ $especie->nombre }}">
                            @foreach ($especie->razas as $raza)
                                <option value="{{ $raza->getKey() }}" @selected(old('id_raza') == $raza->getKey())>{{ $raza->nombre }}</option>
                            @endforeach
                        </optgroup>
                    @endforeach
                </select>
            </label>
            <label class="block text-sm font-semibold">Sexo
                <select name="sexo" required class="mt-1 block w-full rounded-lg border p-2">
                    <option value="">Selecciona el sexo</option>
                    <option value="MACHO" @selected(old('sexo') === 'MACHO')>Macho</option>
                    <option value="HEMBRA" @selected(old('sexo') === 'HEMBRA')>Hembra</option>
                </select>
            </label>
            <x-field label="Fecha de nacimiento"><x-input type="date" name="fecha_nacimiento" value="{{ old('fecha_nacimiento') }}" /></x-field>
            <x-button type="submit">Registrar mascota</x-button>
        </form>
    </div>
</x-layout>
