@extends('layouts.app')

@section('title', 'Programar Servicio a Domicilio — La Petdiatría')

@section('content')
<div class="max-w-3xl mx-auto space-y-6">

    <!-- Breadcrumb y encabezado -->
    <div class="flex items-center justify-between">
        <div>
            <div class="flex items-center gap-2 text-xs text-slate-400">
                <a href="{{ route('domicilios.index') }}" data-modal-close class="hover:text-primary-600 transition-colors">Servicio a Domicilio</a>
                <span>/</span>
                <span class="text-slate-600 font-medium">Programar Visita</span>
            </div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900 mt-1">Programar Visita o Traslado <x-cu-marker code="CU21" /></h1>
        </div>
        <a
            href="{{ route('domicilios.index') }}" data-modal-close
            class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-2xs hover:bg-slate-50 transition-colors"
        >
            <i data-lucide="arrow-left" class="size-4 text-slate-400"></i>
            <span>Volver</span>
        </a>
    </div>

    <!-- Formulario de Solicitud -->
    <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs">
        <form
            action="{{ route('domicilios.store') }}"
            method="POST"
            class="space-y-5"
            data-modal-submit
            data-inline-submit
            x-data="horariosReserva(true)"
            data-disponibilidad-url="{{ route('domicilios.disponibilidad') }}"
            data-hora-inicial="{{ old('hora') }}"
            @change="alCambiarDatos($event)"
            @submit="if (!hora || cargandoHorarios) $event.preventDefault()"
        >
            @csrf
            <p role="status" data-async-status class="empty:hidden rounded-xl bg-slate-100 p-3 text-sm text-slate-800"></p>
            <x-errores-formulario />

            <!-- Paciente / Mascota -->
            <div>
                <label for="id_paciente" class="block text-xs font-semibold text-slate-700 mb-1">Paciente / Mascota <span class="text-rose-500">*</span></label>
                <select
                    id="id_paciente"
                    name="id_paciente"
                    required
                    class="w-full rounded-xl border border-slate-200 bg-slate-50/50 p-2.5 text-xs text-slate-800 focus-ring"
                >
                    <option value="">-- Selecciona el paciente --</option>
                    @foreach ($pacientes as $pac)
                        <option value="{{ $pac->id_paciente }}" {{ old('id_paciente') == $pac->id_paciente ? 'selected' : '' }}>
                            🐾 {{ $pac->nombre }} — Tutor: {{ $pac->propietario?->persona?->nombre }} {{ $pac->propietario?->persona?->apellido1 }} (Tel: {{ $pac->propietario?->persona?->telefono ?? 'S/T' }})
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Servicios Solicitados a Domicilio -->
            <div>
                <label class="block text-xs font-semibold text-slate-700 mb-2">Servicios Solicitados <span class="text-rose-500">*</span></label>
                <div class="grid grid-cols-1 sm:grid-cols-2 gap-2 max-h-48 overflow-y-auto p-2 border border-slate-200 rounded-xl bg-slate-50/30">
                    @foreach ($serviciosDomicilio as $serv)
                        <label class="flex items-center gap-2 p-2 rounded-lg bg-white border border-slate-100 hover:bg-slate-50 cursor-pointer">
                            <input
                                type="checkbox"
                                name="servicios[]"
                                value="{{ $serv->id_servicio }}"
                                @checked(in_array($serv->id_servicio, (array) old('servicios', [])))
                                class="rounded border-slate-300 text-primary-600 focus:ring-primary-500"
                            />
                            <div class="text-xs">
                                <span class="font-medium text-slate-800">{{ $serv->nombre }}</span>
                                <span class="text-slate-400 font-mono ml-1">(Bs. {{ number_format((float)$serv->precio_base, 2) }})</span>
                            </div>
                        </label>
                    @endforeach
                </div>
            </div>

            <!-- Profesional Asignado -->
            <div>
                <label class="mb-4 block text-sm font-semibold">Unidad móvil <x-cu-marker code="CU21" />
                    <select name="id_vehiculo" required class="block w-full rounded border p-2">
                        <option value="">Selecciona una unidad...</option>
                        @foreach($unidades as $unidad)
                            <option value="{{ $unidad->id_vehiculo }}" @selected(old('id_vehiculo') == $unidad->id_vehiculo)>{{ $unidad->placa }} · {{ $unidad->modelo }}</option>
                        @endforeach
                    </select>
                </label>
                <label for="id_profesional" class="block text-xs font-semibold text-slate-700 mb-1">Profesional asignado <span class="text-rose-500">*</span></label>
                <select
                    id="id_profesional"
                    name="id_profesional" required
                    x-profesionales="criteriosProfesionales"
                    data-profesionales-url="{{ route('profesionales.compatibles') }}"
                    class="w-full rounded-xl border border-slate-200 bg-slate-50/50 p-2.5 text-xs text-slate-800 focus-ring"
                >
                    <option value="">Seleccione un profesional habilitado para los servicios solicitados</option>
                    @foreach ($profesionales as $pro)
                        <option value="{{ $pro->id_persona }}" {{ old('id_profesional') == $pro->id_persona ? 'selected' : '' }}>
                            Dr(a). {{ $pro->persona?->nombre }} {{ $pro->persona?->apellido1 }} ({{ $pro->especialidad ?? 'General' }})
                        </option>
                    @endforeach
                </select>
            </div>

            <!-- Fecha y Hora -->
            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label for="fecha" class="block text-xs font-semibold text-slate-700 mb-1">Fecha de la Visita <span class="text-rose-500">*</span></label>
                    <input
                        type="date"
                        id="fecha"
                        name="fecha"
                        value="{{ old('fecha', date('Y-m-d')) }}"
                        required
                        class="w-full rounded-xl border border-slate-200 bg-slate-50/50 p-2.5 text-xs text-slate-800 focus-ring"
                    />
                </div>

                <div>
                    <label for="hora" class="block text-xs font-semibold text-slate-700 mb-1">Horario disponible de recogida o llegada <span class="text-rose-500">*</span></label>
                    <x-horario-reserva id="hora" class="w-full rounded-xl border border-slate-200 bg-slate-50/50 p-2.5 text-xs text-slate-800 focus-ring disabled:opacity-60" />
                </div>
            </div>

            <!-- Dirección y Referencia -->
            <div class="space-y-3 p-4 rounded-xl border border-slate-100 bg-slate-50/50">
                <div class="flex items-center gap-2 text-xs font-bold uppercase tracking-wider text-slate-500">
                    <i data-lucide="map-pin" class="size-4 text-rose-500"></i>
                    <span>Ubicación del Domicilio</span>
                </div>

                <div>
                    <label for="direccion" class="block text-xs font-semibold text-slate-700 mb-1">Dirección Exacta (Calle, N°, Zona) <span class="text-rose-500">*</span></label>
                    <input
                        type="text"
                        id="direccion"
                        name="direccion"
                        value="{{ old('direccion') }}"
                        required
                        placeholder="Ej: Av. Las Américas #450, Edif. Los Pinos, Dpto 3B"
                        class="w-full rounded-xl border border-slate-200 bg-white p-2.5 text-xs text-slate-800 focus-ring"
                    />
                </div>

                <div>
                    <label for="referencia" class="block text-xs font-semibold text-slate-700 mb-1">Referencias para el Conductor</label>
                    <input
                        type="text"
                        id="referencia"
                        name="referencia"
                        value="{{ old('referencia') }}"
                        placeholder="Ej: Frente al parque, portón de rejas negras con timbre lateral"
                        class="w-full rounded-xl border border-slate-200 bg-white p-2.5 text-xs text-slate-800 focus-ring"
                    />
                </div>

                <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                    <div>
                        <label for="distancia_estimada" class="block text-xs font-semibold text-slate-700 mb-1">Distancia Estimada (km)</label>
                        <input
                            type="number"
                            step="0.01"
                            min="0"
                            id="distancia_estimada"
                            name="distancia_estimada"
                            value="{{ old('distancia_estimada', 5.0) }}"
                            class="w-full rounded-xl border border-slate-200 bg-white p-2 text-xs font-mono text-slate-800 focus-ring"
                        />
                    </div>

                    <div>
                        <label for="costo_domicilio" class="block text-xs font-semibold text-slate-700 mb-1">Costo de traslado (Bs.)</label>
                        <input
                            type="number"
                            step="0.01"
                            min="0"
                            id="costo_domicilio"
                            name="costo_domicilio"
                            value="{{ old('costo_domicilio', 30.00) }}"
                            class="w-full rounded-xl border border-slate-200 bg-white p-2 text-xs font-mono font-bold text-slate-900 focus-ring"
                        />
                    </div>
                </div>
            </div>

            <!-- Observaciones -->
            <div>
                <label for="observaciones" class="block text-xs font-semibold text-slate-700 mb-1">Notas especiales de la recogida</label>
                <textarea
                    id="observaciones"
                    name="observaciones"
                    rows="2"
                    placeholder="Ej: Mascota nerviosa con vehículos, llevar transportadora grande..."
                    class="w-full rounded-xl border border-slate-200 bg-slate-50/50 p-2.5 text-xs text-slate-800 focus-ring"
                >{{ old('observaciones') }}</textarea>
            </div>

            <!-- Botones -->
            <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-2">
                <a
                    href="{{ route('domicilios.index') }}" data-modal-close
                    class="rounded-xl border border-slate-200 px-4 py-2 text-xs font-semibold text-slate-600 hover:bg-slate-50"
                >
                    Cancelar
                </a>
                <button
                    type="submit"
                    :disabled="!hora || cargandoHorarios"
                    class="rounded-xl bg-primary-600 px-4 py-2 text-xs font-semibold text-white hover:bg-primary-700 transition-colors shadow-xs disabled:opacity-50"
                >
                    Agendar Servicio a Domicilio
                </button>
            </div>
        </form>
    </div>

</div>
@endsection
