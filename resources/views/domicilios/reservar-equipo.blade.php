<x-layout title="Programar visita a domicilio">
    <div class="mx-auto max-w-3xl space-y-4">
        <h1 class="text-2xl font-bold">Programar visita a domicilio</h1>
        <x-errores-formulario />
        <form method="post" action="{{ route('domicilios.store') }}" class="space-y-4"
            x-data="{ horarios: [], clave: '', consultado: false, mensaje: '', get elegido() { return this.horarios.find(h => h.plan + '|' + h.hora === this.clave); },
                async consultar(form) {
                    this.horarios = []; this.clave = ''; this.consultado = false; this.mensaje = 'Consultando equipos…';
                    const datos = new URLSearchParams([...new FormData(form)].filter(([clave]) => ['fecha', 'id_paciente', 'servicios[]'].includes(clave)));
                    try {
                        const res = await fetch(@js(route('domicilios.equipos.horarios')) + '?' + datos, {headers:{Accept:'application/json'}});
                        const resultado = await res.json();
                        if (!res.ok) throw new Error(resultado.message);
                        this.horarios = resultado; this.consultado = true; this.mensaje = resultado.length ? '' : 'No hay equipos disponibles para los servicios y la fecha seleccionados.';
                    } catch (e) { this.mensaje = e.message || 'No se pudo consultar.'; }
                },
                reiniciar() { this.horarios = []; this.clave = ''; this.consultado = false; this.mensaje = ''; },
            }">
            @csrf
            <label>Mascota y propietario
                <select name="id_paciente" required @change="reiniciar()" class="block w-full rounded-lg border p-2 dark:bg-slate-900">
                    <option value="">Seleccionar</option>
                    @foreach ($pacientes as $p)
                        <option value="{{ $p->getKey() }}" @selected(old('id_paciente') == $p->getKey())>{{ $p->nombre }} · {{ $p->propietario?->persona?->nombre }} {{ $p->propietario?->persona?->apellido1 }}</option>
                    @endforeach
                </select>
            </label>
            <fieldset><legend class="font-semibold">Servicios solicitados</legend>
                <div class="flex flex-wrap gap-3">@foreach ($serviciosDomicilio as $s)
                    <label class="inline-flex min-h-10 items-center gap-2"><input @change="reiniciar()" type="checkbox" name="servicios[]" value="{{ $s->getKey() }}" @checked(in_array($s->getKey(), old('servicios', [])))> {{ $s->nombre }}</label>
                @endforeach</div>
            </fieldset>
            <label class="block">Fecha <x-input @change="reiniciar()" name="fecha" required type="date" :value="old('fecha')" /></label>
            <x-button type="button" variant="secondary" @click="consultar($el.form)">Consultar horarios del equipo</x-button>
            <p role="status" x-text="mensaje"></p>
            <label x-show="horarios.length" class="block">Equipo y hora disponibles
                <select x-model="clave" class="block w-full rounded-lg border p-2 dark:bg-slate-900"><option value="">Seleccionar</option>
                    <template x-for="h in horarios" :key="h.plan + '|' + h.hora"><option :value="h.plan + '|' + h.hora" x-text="h.hora + ' · ' + h.unidad"></option></template>
                </select>
            </label>
            <input type="hidden" name="id_planificacion" :value="elegido?.plan || ''">
            <input type="hidden" name="hora" :value="elegido?.hora || ''">
            <label class="block">Dirección<x-input required name="direccion" maxlength="255" :value="old('direccion')" /></label>
            <label class="block">Referencia<x-input name="referencia" maxlength="255" :value="old('referencia')" /></label>
            <div class="grid gap-3 sm:grid-cols-2">
                <label>Traslado estimado (km)<x-input name="distancia_estimada" type="number" min="0" step="0.01" :value="old('distancia_estimada')" /></label>
                <label>Costo de traslado (Bs)<x-input name="costo_domicilio" type="number" min="0" step="0.01" :value="old('costo_domicilio', '30.00')" /></label>
            </div>
            <label class="block">Observaciones <textarea name="observaciones" maxlength="500" class="block w-full rounded-lg border p-2 dark:bg-slate-900">{{ old('observaciones') }}</textarea></label>
            <x-button type="submit" x-bind:disabled="!elegido">Confirmar visita</x-button>
        </form>
    </div>
</x-layout>
