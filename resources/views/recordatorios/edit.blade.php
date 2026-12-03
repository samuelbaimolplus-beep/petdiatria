<x-layout title="Editar recordatorio">
    <div class="mx-auto max-w-2xl space-y-4 p-6">
        <a href="{{ route('recordatorios.index') }}" class="text-primary-700">Volver a Recordatorios</a>
        <h1 class="text-xl font-bold">Editar recordatorio de {{ $recordatorio->paciente?->nombre }} <x-cu-marker code="CU26" /></h1>
        <form method="POST" action="{{ route('recordatorios.update', $recordatorio) }}" class="space-y-4 rounded-xl border bg-white p-5">
            @csrf
            @method('PUT')
            @if(!$recordatorio->id_atencion_origen && !$recordatorio->id_cita)
                <label class="block">Mascota
                    <select name="id_paciente" required class="block rounded border p-2">
                        @foreach($pacientes as $paciente)
                            <option value="{{ $paciente->id_paciente }}" @selected(old('id_paciente', $recordatorio->id_paciente) == $paciente->id_paciente)>{{ $paciente->nombre }} · #{{ $paciente->id_paciente }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="block">Tipo
                    <select name="tipo" required class="block rounded border p-2">
                        @foreach(['VACUNA' => 'Vacuna', 'DESPARASITACION' => 'Desparasitación', 'CONTROL' => 'Control', 'CITA' => 'Cita', 'OTRO' => 'Otro'] as $tipo => $label)
                            <option value="{{ $tipo }}" @selected(old('tipo', $recordatorio->tipo) === $tipo)>{{ $label }}</option>
                        @endforeach
                    </select>
                </label>
            @endif
            <label class="block">Fecha y hora <input type="datetime-local" name="fecha_hora_programada" value="{{ old('fecha_hora_programada', \Carbon\Carbon::parse($recordatorio->fecha_hora_programada)->format('Y-m-d\TH:i')) }}" required class="block rounded border p-2"></label>
            <label class="block">Canal
                <select name="medio_envio" required class="block rounded border p-2">
                    @foreach(['EMAIL' => 'Correo', 'WHATSAPP' => 'WhatsApp', 'SMS' => 'SMS'] as $canal => $label)
                        <option value="{{ $canal }}" @selected(old('medio_envio', $recordatorio->medio_envio) === $canal)>{{ $label }}</option>
                    @endforeach
                </select>
            </label>
            <label class="block">Mensaje <textarea name="mensaje" maxlength="500" required class="block w-full rounded border p-2">{{ old('mensaje', $recordatorio->mensaje) }}</textarea></label>
            <button class="rounded-lg bg-primary-600 px-4 py-2 text-white">Guardar cambios</button>
        </form>
    </div>
</x-layout>
