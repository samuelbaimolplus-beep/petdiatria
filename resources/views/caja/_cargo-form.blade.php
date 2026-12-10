<form method="POST" action="{{ $cargo ? route('caja.cargos.update', $cargo) : route('caja.cargos.store') }}" class="mt-3 flex flex-wrap items-end gap-3">
    @csrf
    @if($cargo) @method('PUT') @endif
    @unless($cargo)
        <label>Propietario
            <select x-buscable data-buscar-etiqueta="Propietario" name="id_propietario" required class="block rounded border p-2">
                <option value="">Selecciona...</option>
                @foreach($propietarios as $propietario)
                    <option value="{{ $propietario->id_persona }}">{{ $propietario->persona?->nombre }} {{ $propietario->persona?->apellido1 }}</option>
                @endforeach
            </select>
        </label>
    @endunless
    <label>Concepto del servicio o producto <input name="concepto" value="{{ $cargo?->concepto }}" required maxlength="255" class="block rounded border p-2"></label>
    <label>Monto (Bs) <input name="monto" type="number" step="0.01" min="0.01" value="{{ $cargo?->monto }}" required class="block rounded border p-2"></label>
    @if(auth()->user()->hasRole(['SUPER_ADMIN', 'ADMIN']))
        <label>Descuento (Bs) <input name="descuento" type="number" step="0.01" min="0" value="{{ $cargo?->descuento ?? 0 }}" class="block rounded border p-2"></label>
    @endif
    <button class="rounded bg-primary-600 px-4 py-2 text-white">Guardar cargo</button>
</form>
