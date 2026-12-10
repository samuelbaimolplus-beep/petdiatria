@extends('layouts.app')
@section('title','Registrar atención urgente — La Petdiatría')
@section('content')
<div class="mx-auto max-w-3xl space-y-5"><h1 class="text-2xl font-bold">Registrar atención urgente <x-cu-marker code="CU15" /></h1>
<p>El ingreso crea una atención sin cita previa. Recepción registra el motivo administrativo; el personal veterinario autorizado completa los datos clínicos.</p>
@if($errors->any())<div role="alert" class="rounded bg-rose-50 p-4 text-rose-800">{{ $errors->first() }}</div>@endif
<form method="POST" action="{{ route('atenciones.store-urgente') }}" class="space-y-4 rounded-xl bg-white p-5 shadow-sm">@csrf
<label class="block">Mascota existente<select x-buscable data-buscar-etiqueta="Paciente o mascota" data-buscar-url="{{ route('pacientes.seleccion', 'urgencia') }}" name="id_paciente" class="block w-full rounded border p-2">
    <option value="">Selecciona...</option>
    @if ($pacienteSeleccionado)
        <x-opcion-paciente :paciente="$pacienteSeleccionado" seleccionado />
    @endif
</select></label>
<details @if(old('provisional_nombre')) open @endif class="rounded border p-3">
    <summary class="cursor-pointer font-semibold">Registrar aquí una mascota nueva <x-cu-marker code="CU15" /></summary>
    <p class="my-2 text-sm">Deja vacía la selección de mascota existente para usar este formulario.</p>
    @include('clientes._datos-paciente-provisional', ['prefijo' => 'provisional_'])
    <label class="mt-3 block">Propietario identificado
        <select x-buscable data-buscar-etiqueta="Propietario" name="provisional_id_propietario" class="block w-full rounded border p-2">
            <option value="">Propietario pendiente de identificar</option>
            @foreach($propietarios as $propietario)
                <option value="{{ $propietario->id_persona }}" @selected(old('provisional_id_propietario') == $propietario->id_persona)>{{ $propietario->persona?->nombre }} {{ $propietario->persona?->apellido1 }}</option>
            @endforeach
        </select>
    </label>
</details>
<label class="block">Profesional responsable<select x-buscable data-buscar-etiqueta="Profesional" required name="id_profesional" class="block w-full rounded border p-2"><option value="">Selecciona...</option>@foreach($profesionales as $p)<option value="{{ $p->id_persona }}" @selected(old('id_profesional') == $p->id_persona)>{{ $p->persona?->nombre }} {{ $p->persona?->apellido1 }}</option>@endforeach</select></label>
<label class="block">Servicio solicitado<select x-buscable data-buscar-etiqueta="Servicio" required name="id_servicio" class="block w-full rounded border p-2"><option value="">Selecciona...</option>@foreach($servicios as $s)<option value="{{ $s->id_servicio }}" @selected(old('id_servicio') == $s->id_servicio)>{{ $s->nombre }}</option>@endforeach</select></label>
<label class="block">Motivo de urgencia<textarea required name="motivo_urgencia" maxlength="255" class="block w-full rounded border p-2">{{ old('motivo_urgencia') }}</textarea></label>
@if(auth()->user()->canWriteClinical())
@foreach(['anamnesis'=>'Anamnesis','sintomas'=>'Síntomas','observaciones'=>'Observaciones clínicas'] as $campo=>$label)<label class="block">{{ $label }}<textarea name="{{ $campo }}" class="block w-full rounded border p-2">{{ old($campo) }}</textarea></label>@endforeach
<div class="grid gap-3 sm:grid-cols-2">@foreach(['peso'=>'Peso (kg)','temperatura'=>'Temperatura (°C)','frecuencia_cardiaca'=>'Frecuencia cardíaca','frecuencia_respiratoria'=>'Frecuencia respiratoria'] as $campo=>$label)<label>{{ $label }}<input type="number" step="any" name="{{ $campo }}" value="{{ old($campo) }}" class="block w-full rounded border p-2"></label>@endforeach</div>
@endif
<button class="rounded bg-rose-600 p-3 text-white">Registrar ingreso urgente</button><a href="{{ route('atenciones.index') }}" class="ml-3">Cancelar</a>
</form></div>
@endsection
