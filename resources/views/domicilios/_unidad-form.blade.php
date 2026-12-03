<form method="POST" action="{{ $unidad ? route('domicilios.unidades.update', $unidad) : route('domicilios.unidades.store') }}" class="mt-3 flex flex-wrap items-end gap-3">
    @csrf
    @if($unidad) @method('PUT') @endif
    <label>Placa <input name="placa" value="{{ $unidad?->placa }}" maxlength="30" required class="block rounded border p-2"></label>
    <label>Modelo <input name="modelo" value="{{ $unidad?->modelo }}" maxlength="100" required class="block rounded border p-2"></label>
    <label>Estado
        <select name="estado" required class="block rounded border p-2">
            @foreach(['DISPONIBLE' => 'Disponible', 'MANTENIMIENTO' => 'En mantenimiento', 'INACTIVO' => 'Inactiva'] as $estado => $nombre)
                <option value="{{ $estado }}" @selected($unidad?->estado === $estado)>{{ $nombre }}</option>
            @endforeach
        </select>
    </label>
    <button class="rounded-lg bg-primary-600 px-4 py-2 text-white">Guardar unidad</button>
</form>
