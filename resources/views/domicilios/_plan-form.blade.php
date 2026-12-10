<form method="post" action="{{ isset($planificacion) ? route('domicilios.planificaciones.update', $planificacion) : route('domicilios.planificaciones.store') }}"
    class="space-y-4 rounded-xl border p-4 dark:border-slate-700"
    x-data="{ sugerencias: [], aviso: '', async sugerir(form) {
        this.aviso = 'Revisando turnos y capacitación…';
        try {
            const datosForm = new FormData(form);
            const parametros = new URLSearchParams([...datosForm].filter(([campo]) =>
                ['inicio', 'fin', 'id_planificacion', 'servicios[]'].includes(campo)));
            const res = await fetch(@js(route('domicilios.planificaciones.sugerir')) + '?' + parametros, {headers: {Accept: 'application/json'}});
            const datos = await res.json();
            if (!res.ok) throw new Error(datos.message);
            this.sugerencias = datos;
            this.aviso = datos.length ? '' : 'No hay integrantes compatibles para el bloque y los servicios seleccionados.';
        } catch (e) { this.sugerencias = []; this.aviso = e.message || 'No se pudo consultar.' }
    } }">
    @csrf
    @isset($planificacion)
        @method('PUT')
        <input type="hidden" name="id_planificacion" value="{{ $planificacion->getKey() }}">
    @endisset
    <h2 class="font-semibold">{{ isset($planificacion) ? 'Corregir bloque o sustituir integrantes' : 'Planificar bloque' }}</h2>
    <div class="grid gap-3 sm:grid-cols-2">
        @foreach (['inicio' => 'Inicio', 'fin' => 'Fin'] as $campo => $etiqueta)
            <label>{{ $etiqueta }}<x-input name="{{ $campo }}" required type="datetime-local" :value="old($campo, ($planificacion->{$campo} ?? null)?->format('Y-m-d\TH:i'))" /></label>
        @endforeach
        <label>Unidad móvil
            <select required name="id_vehiculo" class="block w-full rounded-lg border p-2 dark:bg-slate-900">
                <option value="">Seleccionar</option>
                @foreach ($unidades as $unidad)
                    <option value="{{ $unidad->getKey() }}" @selected((int) old('id_vehiculo', $planificacion->id_vehiculo ?? 0) === $unidad->getKey())>{{ $unidad->placa }} · {{ $unidad->modelo }}</option>
                @endforeach
            </select>
        </label>
        <label>Minutos de traslado y margen <x-input required type="number" name="traslado_minutos" min="1" max="180" :value="old('traslado_minutos', $planificacion->traslado_minutos ?? 15)" /></label>
    </div>
    <fieldset class="space-y-2"><legend class="font-semibold">Servicios ofrecidos en el bloque</legend>
        <div class="flex flex-wrap gap-3">
            @foreach ($oferta as $item)
                <label class="inline-flex min-h-10 items-center gap-2"><input type="checkbox" name="servicios[]" value="{{ $item->getKey() }}" @checked(in_array($item->getKey(), old('servicios', isset($planificacion) ? $planificacion->servicios->modelKeys() : [])))> {{ $item->nombre }}</label>
            @endforeach
        </div>
    </fieldset>
    <fieldset class="space-y-2"><legend class="font-semibold">Equipo asignado</legend>
        <x-button type="button" variant="secondary" @click="sugerir($el.form)">Sugerir integrantes</x-button>
        <p x-text="aviso" role="status"></p>
        <div class="grid gap-2 sm:grid-cols-2">
            @foreach (($planificacion->integrantes ?? collect()) as $p)
                <label x-show="!sugerencias.some(p => p.id === {{ $p->getKey() }})" class="flex gap-2"><input :disabled="sugerencias.some(p => p.id === {{ $p->getKey() }})" checked type="checkbox" name="integrantes[]" value="{{ $p->getKey() }}"> {{ $p->persona->nombre }} {{ $p->persona->apellido1 }}</label>
            @endforeach
            <template x-for="p in sugerencias" :key="p.id">
                <label class="flex min-h-11 items-center gap-2 rounded-lg border p-2"><input type="checkbox" name="integrantes[]" :value="p.id"
                    :checked="@js(old('integrantes', isset($planificacion) ? $planificacion->integrantes->modelKeys() : [])).map(Number).includes(p.id)">
                    <span><strong x-text="p.nombre"></strong><span class="block text-xs" x-text="p.servicios.join(', ')"></span></span>
                </label>
            </template>
        </div>
    </fieldset>
    <label class="block">Observaciones <textarea name="observaciones" maxlength="500" class="block w-full rounded-lg border p-2 dark:bg-slate-900">{{ old('observaciones', $planificacion->observaciones ?? '') }}</textarea></label>
    <x-button type="submit">Confirmar planificación</x-button>
</form>
