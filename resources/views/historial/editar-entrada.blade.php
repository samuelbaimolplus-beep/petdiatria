<x-layout title="Editar entrada clínica">
    <div class="mx-auto max-w-3xl space-y-5 p-6">
        <a href="{{ route('historial.show', $entrada->id_paciente) }}" class="text-primary-700">Volver al historial</a>
        <h1 class="text-xl font-bold">Editar entrada clínica #{{ $entrada->id_atencion }} <x-cu-marker code="CU08" /></h1>
        <form method="POST" action="{{ route('historial.entradas.update', [$entrada->id_paciente, $entrada->id_atencion]) }}" class="space-y-4 rounded-xl border bg-white p-5">
            @csrf
            @method('PUT')
            <label class="block">Motivo de consulta
                <input name="motivo_consulta" class="block w-full rounded border p-2" required maxlength="200" value="{{ old('motivo_consulta', $vet->motivo_consulta) }}">
            </label>
            @foreach(['anamnesis' => 'Antecedentes de la consulta', 'sintomas' => 'Síntomas', 'examen_fisico' => 'Examen físico', 'conclusion' => 'Conclusión', 'observaciones_clinicas' => 'Observaciones clínicas'] as $campo => $label)
                <label class="block">{{ $label }}
                    <textarea name="{{ $campo }}" class="block w-full rounded border p-2">{{ old($campo, $vet->$campo) }}</textarea>
                </label>
            @endforeach
            <div class="grid gap-3 sm:grid-cols-2">
                @foreach(['peso' => 'Peso (kg)', 'temperatura' => 'Temperatura (°C)', 'frecuencia_cardiaca' => 'Frecuencia cardíaca', 'frecuencia_respiratoria' => 'Frecuencia respiratoria'] as $campo => $label)
                    <label>{{ $label }}
                        <input type="number" step="{{ in_array($campo, ['peso', 'temperatura'], true) ? '0.01' : '1' }}" name="{{ $campo }}" value="{{ old($campo, $signos?->$campo) }}" class="block w-full rounded border p-2">
                    </label>
                @endforeach
            </div>
            <label class="block">Fecha de seguimiento
                <input type="date" name="fecha_reconsulta" value="{{ old('fecha_reconsulta', $vet->fecha_reconsulta ? \Carbon\Carbon::parse($vet->fecha_reconsulta)->toDateString() : '') }}" class="block rounded border p-2">
            </label>
            <button class="rounded-lg bg-primary-600 px-4 py-2 text-white">Guardar cambios</button>
        </form>
    </div>
</x-layout>
