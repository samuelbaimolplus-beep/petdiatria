@extends('layouts.app')
@section('title', 'Consultar disponibilidad — La Petdiatría')
@section('content')
<div class="pet-page-shell space-y-5">
    <div>
        <p class="text-xs font-bold uppercase tracking-wider text-primary-600">Agenda</p>
        <h1 class="mt-1 text-2xl font-bold text-slate-900 dark:text-slate-100">Consultar disponibilidad <x-cu-marker code="CU14" /></h1>
        <p class="mt-1 max-w-3xl text-sm text-slate-600 dark:text-slate-400">Selecciona la mascota y los servicios para calcular la duración y consultar espacios completos. La reserva se confirma al guardar la cita.</p>
    </div>
    @if($errors->any()) <div role="alert" class="rounded-xl bg-rose-50 p-4 text-rose-800">{{ $errors->first() }}</div> @endif
    <form x-data="{ pacienteFiltro: @js((string) request('id_paciente', '')), serviciosFiltro: @js(array_map('strval', (array) request('servicios', []))) }" method="GET" action="{{ route('citas.disponibilidad') }}" class="pet-form-grid rounded-xl border border-slate-200 bg-white p-4 shadow-soft dark:border-slate-800 dark:bg-slate-900 md:p-5">
        <label class="pet-form-half space-y-1 text-sm font-semibold">Mascota o paciente<select x-buscable="pacienteFiltro" data-buscar-etiqueta="Paciente o mascota" data-buscar-url="{{ route('pacientes.seleccion', 'disponibilidad') }}" name="id_paciente" x-model="pacienteFiltro" required class="block w-full rounded-lg border p-2">
            <option value="">Selecciona...</option>
            @if ($pacienteSeleccionado)
                <x-opcion-paciente :paciente="$pacienteSeleccionado" seleccionado />
            @endif
        </select></label>
        <label class="pet-form-half space-y-1 text-sm font-semibold">Fecha<input type="date" name="fecha" value="{{ request('fecha', now()->toDateString()) }}" required class="block w-full rounded-lg border p-2"></label>
        <fieldset class="pet-form-field rounded-xl border border-slate-200 p-3 dark:border-slate-800"><legend class="px-1 text-sm font-semibold">Servicios</legend><div class="grid gap-2 sm:grid-cols-2 lg:grid-cols-3">@foreach($servicios as $s)<label class="flex items-center gap-2 rounded-lg bg-slate-50 px-3 py-2 text-sm dark:bg-slate-800"><input type="checkbox" name="servicios[]" x-model="serviciosFiltro" value="{{ $s->id_servicio }}" @checked(in_array($s->id_servicio,(array)request('servicios',[])))> {{ $s->nombre }}</label>@endforeach</div></fieldset>
        <label class="pet-form-half space-y-1 text-sm font-semibold">Profesional<select x-buscable data-buscar-etiqueta="Profesional" name="id_profesional" disabled data-profesionales-requiere-servicios x-profesionales="{ paciente: pacienteFiltro, servicios: serviciosFiltro, contexto: 'citas' }" data-profesionales-url="{{ route('profesionales.compatibles') }}" data-profesionales-placeholder="Todos los habilitados" class="block w-full rounded-lg border p-2"><option value="">Todos los habilitados</option>@foreach($profesionales as $p)<option value="{{ $p->id_persona }}" @selected(request('id_profesional') == $p->id_persona)>{{ $p->persona?->nombre }} {{ $p->persona?->apellido1 }}</option>@endforeach</select></label>
        <div class="pet-form-half flex items-end gap-2"><button class="inline-flex min-h-10 flex-1 items-center justify-center gap-2 rounded-lg bg-primary-700 px-4 py-2 text-sm font-semibold text-white"><i data-lucide="calendar-search" class="size-4"></i>Consultar horarios</button><a href="{{ route('citas.index') }}" class="inline-flex min-h-10 items-center rounded-lg border border-slate-300 px-4 text-sm font-semibold text-slate-700 dark:border-slate-700 dark:text-slate-300">Volver</a></div>
    </form>
    @if($duracion)<p class="font-semibold">Duración calculada: {{ $duracion }} minutos.</p>@endif
    @if($mensaje)<p role="status" class="rounded-lg bg-amber-50 p-4">{{ $mensaje }}</p>@endif
    @foreach($grupos as $grupo)
    <section class="rounded-xl border border-slate-200 bg-white p-4 shadow-soft dark:border-slate-800 dark:bg-slate-900"><h2 class="font-bold text-slate-900 dark:text-slate-100">{{ $grupo['nombre'] }}</h2>
        <div class="mt-3 flex flex-wrap gap-2">@forelse($grupo['slots'] as $espacio)
            <a class="rounded-lg border border-indigo-300 p-3 text-indigo-800" href="{{ route('citas.index', ['fecha'=>request('fecha'),'nuevo'=>1,'id_paciente'=>request('id_paciente'),'id_profesional'=>$grupo['id_profesional'],'servicios'=>request('servicios'),'hora'=>$espacio['hora']]) }}">{{ $espacio['texto_visible'] }}</a>
        @empty <p>{{ $grupo['tiene_horarios'] ? 'Sin espacios libres para esta duración.' : 'Sin horarios activos configurados.' }}</p>@endforelse</div>
    </section>
    @endforeach
</div>
@endsection
