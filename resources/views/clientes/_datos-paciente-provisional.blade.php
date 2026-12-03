<div class="grid gap-4 sm:grid-cols-3">
    <label>Nombre o identificación provisional
        <input class="block w-full rounded border p-2" @if(empty($prefijo)) required @endif name="{{ $prefijo ?? '' }}nombre" value="{{ old(($prefijo ?? '').'nombre') }}" maxlength="50">
    </label>
    <label>Raza
        <select class="block w-full rounded border p-2" @if(empty($prefijo)) required @endif name="{{ $prefijo ?? '' }}id_raza">
            <option value="">Selecciona...</option>
            @foreach($razas as $raza)
                <option value="{{ $raza->id_raza }}" @selected(old(($prefijo ?? '').'id_raza') == $raza->id_raza)>{{ $raza->especie?->nombre }} · {{ $raza->nombre }}</option>
            @endforeach
        </select>
    </label>
    <label>Sexo
        <select class="block w-full rounded border p-2" @if(empty($prefijo)) required @endif name="{{ $prefijo ?? '' }}sexo">
            <option value="">Selecciona...</option>
            <option value="MACHO" @selected(old(($prefijo ?? '').'sexo') === 'MACHO')>Macho</option>
            <option value="HEMBRA" @selected(old(($prefijo ?? '').'sexo') === 'HEMBRA')>Hembra</option>
        </select>
    </label>
</div>
