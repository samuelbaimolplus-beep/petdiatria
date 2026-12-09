@extends('layouts.app')
@section('title', 'Consultar disponibilidad — La Petdiatría')
@section('content')
<div class="space-y-5">
    <h1 class="text-2xl font-bold">Consultar disponibilidad <x-cu-marker code="CU14" /></h1>
    <p class="text-sm text-slate-600">Selecciona la mascota y los servicios para calcular la duración y consultar espacios completos. La reserva se confirma al guardar la cita.</p>
    @if($errors->any()) <div role="alert" class="rounded-xl bg-rose-50 p-4 text-rose-800">{{ $errors->first() }}</div> @endif
    <form x-data="{ pacienteFiltro: @js((string) request('id_paciente', '')), serviciosFiltro: @js(array_map('strval', (array) request('servicios', []))) }" method="GET" action="{{ route('citas.disponibilidad') }}" class="grid gap-4 rounded-xl bg-white p-5 shadow-sm md:grid-cols-2">
        <label>Paciente<select name="id_paciente" x-model="pacienteFiltro" required class="block w-full rounded-lg border p-2"><option value="">Selecciona...</option>@foreach($pacientes as $p)<option value="{{ $p->id_paciente }}" @selected(request('id_paciente') == $p->id_paciente)>{{ $p->nombre }} — {{ $p->propietario?->persona?->nombre }}</option>@endforeach</select></label>
        <label>Fecha<input type="date" name="fecha" value="{{ request('fecha', now()->toDateString()) }}" required class="block w-full rounded-lg border p-2"></label>
        <fieldset class="rounded-lg border p-3"><legend>Servicios</legend>@foreach($servicios as $s)<label class="block"><input type="checkbox" name="servicios[]" x-model="serviciosFiltro" value="{{ $s->id_servicio }}" @checked(in_array($s->id_servicio,(array)request('servicios',[])))> {{ $s->nombre }}</label>@endforeach</fieldset>
        <label>Profesional<select name="id_profesional" disabled data-profesionales-requiere-servicios x-profesionales="{ paciente: pacienteFiltro, servicios: serviciosFiltro, contexto: 'citas' }" data-profesionales-url="{{ route('profesionales.compatibles') }}" data-profesionales-placeholder="Todos los habilitados" class="block w-full rounded-lg border p-2"><option value="">Todos los habilitados</option>@foreach($profesionales as $p)<option value="{{ $p->id_persona }}" @selected(request('id_profesional') == $p->id_persona)>{{ $p->persona?->nombre }} {{ $p->persona?->apellido1 }}</option>@endforeach</select></label>
        <button class="rounded-lg bg-indigo-600 p-3 text-white">Consultar horarios</button><a href="{{ route('citas.index') }}" class="p-3">Volver a la agenda</a>
    </form>
    @if($duracion)<p class="font-semibold">Duración calculada: {{ $duracion }} minutos.</p>@endif
    @if($mensaje)<p role="status" class="rounded-lg bg-amber-50 p-4">{{ $mensaje }}</p>@endif
    @foreach($grupos as $grupo)
    <section class="rounded-xl bg-white p-5 shadow-sm"><h2 class="font-bold">{{ $grupo['nombre'] }}</h2>
        <div class="mt-3 flex flex-wrap gap-2">@forelse($grupo['slots'] as $espacio)
            <a class="rounded-lg border border-indigo-300 p-3 text-indigo-800" href="{{ route('citas.index', ['fecha'=>request('fecha'),'nuevo'=>1,'id_paciente'=>request('id_paciente'),'id_profesional'=>$grupo['id_profesional'],'servicios'=>request('servicios'),'hora'=>$espacio['hora']]) }}">{{ $espacio['texto_visible'] }}</a>
        @empty <p>{{ $grupo['tiene_horarios'] ? 'Sin espacios libres para esta duración.' : 'Sin horarios activos configurados.' }}</p>@endforelse</div>
    </section>
    @endforeach
</div>
@endsection
