@props(['id'])

<select
    id="{{ $id }}"
    name="hora"
    x-model="hora"
    :disabled="cargandoHorarios || !horarios.length"
    aria-describedby="{{ $id }}-estado"
    required
    {{ $attributes }}
>
    <option value="" x-text="cargandoHorarios ? 'Consultando…' : 'Selecciona un horario'">Selecciona un horario</option>
    <template x-for="horario in horarios" :key="horario.inicio">
        <option :value="horario.hora" x-text="horario.texto_visible"></option>
    </template>
</select>
<p id="{{ $id }}-estado" role="status" class="mt-1 text-xs text-slate-600" x-text="mensajeHorarios"></p>
