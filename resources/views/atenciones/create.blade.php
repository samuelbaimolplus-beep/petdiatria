@extends('layouts.app')

@section('title', 'Nueva Atención — La Petdiatría')

@section('content')
@php
    $puedeClinica = auth()->user()->canWriteClinical();
    $preciosCita = $cita?->servicios->mapWithKeys(fn ($servicio) => [$servicio->getKey() => $servicio->pivot->costo_estimado]) ?? [];
@endphp
<div class="space-y-6" x-data="{
    estadoInicial: {{ Js::from(old('estado', $cita?->servicioDomicilio?->id_planificacion ? 'EN_CURSO' : 'PENDIENTE')) }},
    tipoAtencion: {{ Js::from(!$puedeClinica ? 'ESTETICA' : old('tipo_atencion', (request('tipo') === 'ESTETICA' || $cita?->servicios->first()?->categoria === 'ESTETICA') ? 'ESTETICA' : 'VETERINARIA')) }},
    preciosPromocion: {{ Js::from($promociones->mapWithKeys(fn ($p) => [$p->id_paquete => $p->totalPromocionCentavos() / 100])) }},
    idPromocion: {{ Js::from((string) old('id_promocion', '')) }},
    idPaciente: {{ Js::from((string) old('id_paciente', $cita?->id_paciente ?? '')) }},
    especiesPaciente: {{ Js::from($pacientes->mapWithKeys(fn ($p) => [$p->id_paciente => $p->id_especie])) }},
    serviciosRows: [
        @if (is_array(old('servicios')) && old('servicios') !== [])
            @foreach (old('servicios') as $row)
                @php
                    $servicioId = data_get($row, 'id_servicio');
                    $servicioCitado = $cita?->servicios->firstWhere('id_servicio', $servicioId);
                    $servicio = $servicios->firstWhere('id_servicio', $servicioId);
                    $paciente = $pacientes->firstWhere('id_paciente', old('id_paciente'));
                    $precio = $servicioCitado?->pivot->costo_estimado ?? $servicio?->precioParaEspecie($paciente?->id_especie) ?? 0;
                @endphp
                { id_servicio: {{ Js::from(is_scalar($servicioId) ? (string) $servicioId : '') }}, precio: {{ (float) $precio }}, cantidad: {{ Js::from(data_get($row, 'cantidad', 1)) }}, descuento: {{ Js::from(data_get($row, 'descuento', 0)) }} },
            @endforeach
        @elseif ($cita && $cita->servicios->isNotEmpty())
            @foreach ($cita->servicios as $s)
                { id_servicio: '{{ $s->id_servicio }}', precio: {{ (float) ($s->pivot->costo_estimado ?? $s->precio_base) }}, cantidad: 1, descuento: 0 },
            @endforeach
        @else
            { id_servicio: '', precio: 0, cantidad: 1, descuento: 0 }
        @endif
    ],
    ejecutores: {{ Js::from($ejecutores) }},
    catalogoServicios: {{ Js::from($servicios) }},
    preciosCita: {{ Js::from($preciosCita) }},
    calcularTotal() {
        if (this.idPromocion) return this.preciosPromocion[this.idPromocion] || 0;
        return this.serviciosRows.reduce((acc, row) => {
            let sub = (parseFloat(row.precio || 0) * parseFloat(row.cantidad || 1)) - parseFloat(row.descuento || 0);
            return acc + (sub > 0 ? sub : 0);
        }, 0);
    },
    actualizarPrecio(index) {
        let srvId = this.serviciosRows[index].id_servicio;
        let srv = this.catalogoServicios.find(s => s.id_servicio == srvId);
        if (srv) {
            this.serviciosRows[index].precio = parseFloat(this.preciosCita[srvId] ?? srv.tarifas_especie.find(t => t.id_especie == this.especiesPaciente[this.idPaciente])?.precio ?? srv.precio_base ?? 0);
        } else {
            this.serviciosRows[index].precio = 0;
        }
    },
    agregarServicio() {
        this.serviciosRows.push({ id_servicio: '', precio: 0, cantidad: 1, descuento: 0 });
    },
    quitarServicio(index) {
        if (this.serviciosRows.length > 1) {
            this.serviciosRows.splice(index, 1);
        }
    }
}">
    {{-- Breadcrumb y Header --}}
    <div class="flex flex-col sm:flex-row sm:items-center sm:justify-between gap-4">
        <div>
            <div class="flex items-center gap-2 text-xs text-slate-500 mb-1">
                <a href="{{ route('atenciones.index') }}" data-modal-close class="hover:text-indigo-600 transition-colors">Atenciones</a>
                <span>/</span>
                <span class="text-slate-700 font-medium">Nueva Atención</span>
            </div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Registrar Nueva Atención</h1>
            <p class="text-sm text-slate-500 mt-1">Registre el ingreso de un paciente a consultorio médico o al área de estética canina/felina.</p>
        </div>

        <div class="flex items-center gap-3">
            <a href="{{ route('atenciones.index') }}" data-modal-close class="inline-flex items-center gap-2 px-3.5 py-2 border border-slate-200 text-slate-700 text-sm font-semibold rounded-xl hover:bg-slate-50 transition-colors">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18" />
                </svg>
                <span>Volver</span>
            </a>
        </div>
    </div>

    <x-errores-formulario />

    @if ($cita)
        <div class="p-4 bg-indigo-50/70 border border-indigo-100 rounded-xl flex items-center justify-between">
            <div class="flex items-center gap-3">
                <div class="w-10 h-10 rounded-xl bg-indigo-600 text-white flex items-center justify-center font-bold text-sm">
                    <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M8 7V3m8 4V3m-9 8h10M5 21h14a2 2 0 002-2V7a2 2 0 00-2-2H5a2 2 0 00-2 2v12a2 2 0 002 2z" />
                    </svg>
                </div>
                <div>
                    <p class="text-sm font-semibold text-indigo-950">Atención derivada de Cita #{{ $cita->id_cita }}</p>
                    <p class="text-xs text-indigo-700">Paciente: <span class="font-medium">{{ $cita->paciente->nombre }}</span> · Agendada para: {{ \Carbon\Carbon::parse($cita->fecha_hora_inicio)->isoFormat('D MMM YYYY, HH:mm') }}</p>
                </div>
            </div>
        </div>
    @endif

    <form id="formAtencion" method="POST" action="{{ route('atenciones.store') }}" data-modal-submit data-inline-submit class="space-y-6">
        <p role="status" data-async-status class="empty:hidden rounded-xl bg-slate-100 p-3 text-sm text-slate-800"></p>
        @csrf
        @if ($cita)
            <input type="hidden" name="id_cita" value="{{ $cita->id_cita }}">
        @endif

        {{-- PASO 1: PACIENTE Y PROFESIONAL --}}
        <div class="bg-white rounded-xl border border-slate-200/80 shadow-xs p-6 space-y-4">
            <h2 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-2">1. Datos Generales de la Atención</h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 lg:grid-cols-3 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Paciente *</label>
                    @if ($cita)
                        <input type="hidden" name="id_paciente" value="{{ $cita->id_paciente }}">
                        <input type="text" disabled value="{{ $cita->paciente->nombre }} ({{ $cita->paciente->propietario->persona->nombre }} {{ $cita->paciente->propietario->persona->apellido1 }})" class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg bg-slate-50 text-slate-700">
                    @else
                        <select name="id_paciente" x-model="idPaciente" @change="serviciosRows.forEach((_, i) => actualizarPrecio(i))" required class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500">
                            <option value="">Seleccione paciente...</option>
                            @foreach ($pacientes as $pac)
                                <option value="{{ $pac->id_paciente }}">
                                    {{ $pac->nombre }} — {{ $pac->especie->nombre ?? 'Mascota' }} (Dueño: {{ $pac->propietario->persona->nombre ?? '' }} {{ $pac->propietario->persona->apellido1 ?? '' }})
                                </option>
                            @endforeach
                        </select>
                    @endif
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Profesional Responsable *</label>
                    <select name="id_profesional" required
                        @unless($cita)
                            x-profesionales="{ paciente: idPaciente, servicios: serviciosRows.map(s => s.id_servicio), tipo: tipoAtencion, promocion: idPromocion, contexto: 'atenciones' }"
                            data-profesionales-url="{{ route('profesionales.compatibles') }}"
                        @endunless
                        class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500">
                        <option value="">Seleccione profesional...</option>
                        @foreach ($profesionales as $p)
                            <option value="{{ $p->id_persona }}" @selected(old('id_profesional', $cita?->id_profesional) == $p->id_persona)>
                                {{ $p->persona->nombre }} {{ $p->persona->apellido1 }} ({{ $p->especialidad }})
                            </option>
                        @endforeach
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1" x-text="estadoInicial === 'PENDIENTE' ? 'Fecha y hora de registro *' : 'Fecha y hora de inicio *'">Fecha y hora de registro *</label>
                    <input type="datetime-local" name="fecha_hora_inicio" value="{{ old('fecha_hora_inicio', date('Y-m-d\TH:i')) }}" required class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Tipo de Servicio / Área *</label>
                    <div class="grid grid-cols-2 gap-2">
                        @if($puedeClinica)
                        <button type="button" @click="tipoAtencion = 'VETERINARIA'" :class="tipoAtencion === 'VETERINARIA' ? 'bg-indigo-600 text-white font-bold' : 'bg-slate-100 text-slate-700 font-medium'" class="py-2 px-3 text-xs rounded-lg transition-colors">
                            Atención Médica
                        </button>
                        @endif
                        <button type="button" @click="tipoAtencion = 'ESTETICA'" :class="tipoAtencion === 'ESTETICA' ? 'bg-indigo-600 text-white font-bold' : 'bg-slate-100 text-slate-700 font-medium'" class="py-2 px-3 text-xs rounded-lg transition-colors">
                            Estética y baño
                        </button>
                    </div>
                    <input type="hidden" name="tipo_atencion" :value="tipoAtencion">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Estado Inicial *</label>
                    <select name="estado" x-model="estadoInicial" required class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500">
                        <option value="PENDIENTE" @selected(old('estado', $cita?->servicioDomicilio?->id_planificacion ? 'EN_CURSO' : 'PENDIENTE') === 'PENDIENTE')>EN ESPERA (Aún sin iniciar)</option>
                        <option value="EN_CURSO" @selected(old('estado') === 'EN_CURSO')>EN CURSO (Iniciando ahora)</option>
                        <option value="FINALIZADA" @selected(old('estado') === 'FINALIZADA')>FINALIZADA (Concluida)</option>
                    </select>
                    <p x-show="estadoInicial === 'PENDIENTE'" class="text-xs text-slate-500 mt-1">Al guardar queda en espera. Pulsa «Iniciar atención» cuando comiences a atender al paciente.</p>
                </div>
            </div>
        </div>

        {{-- PASO 2: CAMPOS ESPECÍFICOS SEGÚN TIPO --}}
        {{-- Variante Médica --}}
        <div x-show="tipoAtencion === 'VETERINARIA'" class="bg-white rounded-xl border border-slate-200/80 shadow-xs p-6 space-y-4">
            <h2 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-2">2. Detalle Clínico (Veterinaria) <x-cu-marker code="CU31" /></h2>

            <div class="grid grid-cols-2 sm:grid-cols-4 gap-3">
                <div>
                    <label for="peso" class="block text-xs font-semibold text-slate-700 mb-1">Peso (kg)</label>
                    <input id="peso" type="number" name="peso" value="{{ old('peso') }}" min="0" step="0.01" :disabled="tipoAtencion !== 'VETERINARIA'" class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg">
                </div>
                <div>
                    <label for="temperatura" class="block text-xs font-semibold text-slate-700 mb-1">Temperatura (°C)</label>
                    <input id="temperatura" type="number" name="temperatura" value="{{ old('temperatura') }}" min="30" max="45" step="0.1" :disabled="tipoAtencion !== 'VETERINARIA'" class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg">
                </div>
                <div>
                    <label for="frecuencia_cardiaca" class="block text-xs font-semibold text-slate-700 mb-1">Frec. cardíaca (lpm)</label>
                    <input id="frecuencia_cardiaca" type="number" name="frecuencia_cardiaca" value="{{ old('frecuencia_cardiaca') }}" min="0" step="1" :disabled="tipoAtencion !== 'VETERINARIA'" class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg">
                </div>
                <div>
                    <label for="frecuencia_respiratoria" class="block text-xs font-semibold text-slate-700 mb-1">Frec. respiratoria (rpm)</label>
                    <input id="frecuencia_respiratoria" type="number" name="frecuencia_respiratoria" value="{{ old('frecuencia_respiratoria') }}" min="0" step="1" :disabled="tipoAtencion !== 'VETERINARIA'" class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg">
                </div>
            </div>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Motivo de la Consulta</label>
                    <input type="text" name="motivo_consulta" :required="tipoAtencion === 'VETERINARIA'" :disabled="tipoAtencion !== 'VETERINARIA'" value="{{ old('motivo_consulta') }}" maxlength="255" placeholder="Ej. Control de rutina, tos seca, claudicación pata derecha..." class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500">
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Anamnesis / Antecedentes</label>
                    <textarea name="anamnesis" rows="3" placeholder="Información provista por el tutor, tiempo de evolución, apetito..." class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500"></textarea>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Síntomas y Hallazgos del Examen</label>
                    <textarea name="sintomas" rows="3" placeholder="Signos observados, temperatura, mucosas, auscultación..." class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500"></textarea>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Conclusión / Diagnóstico Presuntivo</label>
                    <textarea name="conclusion" rows="2" placeholder="Diagnóstico principal o conclusión del médico..." class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500"></textarea>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Fecha Sugerida de Reconsulta</label>
                    <input type="date" name="fecha_reconsulta" class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500">
                </div>
            </div>
        </div>

        {{-- Variante Estética --}}
        <div x-show="tipoAtencion === 'ESTETICA'" class="bg-white rounded-xl border border-slate-200/80 shadow-xs p-6 space-y-4" style="display: none;">
            <h2 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-2">2. Detalle del Servicio de estética (estética) <x-cu-marker code="CU35" /></h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Modalidad de Servicio</label>
                    <select name="modalidad" class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500">
                        <option value="BAÑO Y CORTE" @selected(old('modalidad') === 'BAÑO Y CORTE')>Baño y Corte Estándar</option>
                        <option value="BAÑO MEDICADO" @selected(old('modalidad') === 'BAÑO MEDICADO')>Baño Medicado / Dermatológico</option>
                        <option value="CORTE HIGIENICO" @selected(old('modalidad') === 'CORTE HIGIENICO')>Corte Higiénico</option>
                        <option value="DESLANADO" @selected(old('modalidad') === 'DESLANADO')>Deslanado / Cepillado Profundo</option>
                        <option value="TRATAMIENTO_PELAJE" @selected(old('modalidad') === 'TRATAMIENTO_PELAJE')>Tratamiento Hidratante de Pelaje</option>
                    </select>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Estado del Pelaje al Recibir</label>
                    <select name="estado_pelaje" class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500">
                        <option value="BUENO" @selected(old('estado_pelaje') === 'BUENO')>Buen estado general (sin nudos)</option>
                        <option value="ENREDADO_LEVE" @selected(old('estado_pelaje') === 'ENREDADO_LEVE')>Enredado leve</option>
                        <option value="MOTAS_SEVERAS" @selected(old('estado_pelaje') === 'MOTAS_SEVERAS')>Motas severas / Fieltrado</option>
                        <option value="SUCIO" @selected(old('estado_pelaje') === 'SUCIO')>Suciedad abundante</option>
                        <option value="DERMATITIS" @selected(old('estado_pelaje') === 'DERMATITIS')>Presencia de pulgas / Dermatitis visible</option>
                    </select>
                </div>

                <div class="sm:col-span-2">
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Características Observadas / Instrucciones del Tutor</label>
                    <textarea name="caracteristicas_observadas" rows="3" placeholder="Ej. No cortar mucho las orejas, aplicar perfume hipoalergénico, cicatriz en lomo..." class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500">{{ old('caracteristicas_observadas') }}</textarea>
                </div>
            </div>
        </div>

        @if ($cita?->servicioDomicilio)
            <div class="rounded-xl border border-slate-200 bg-white p-4">
                <p class="text-sm font-semibold">Logística a domicilio · Bs. {{ number_format((float) $cita->servicioDomicilio->costo_domicilio, 2) }}</p>
                <label class="mt-2 block text-sm">Nota de conformidad al cierre
                    <textarea name="conformidad" maxlength="2000" class="mt-1 block w-full rounded-lg border border-slate-200 p-2">{{ old('conformidad') }}</textarea>
                </label>
            </div>
        @endif

        <div x-show="tipoAtencion === 'ESTETICA'" class="space-y-3 rounded-xl border border-slate-200 bg-white p-4">
            <label class="block text-sm">Observaciones de piel y pelaje después del servicio
                <textarea name="observaciones_cierre" :disabled="tipoAtencion !== 'ESTETICA'" maxlength="2000" class="mt-1 block w-full rounded-lg border border-slate-200 p-2">{{ old('observaciones_cierre') }}</textarea>
            </label>
            @if (($productosConsumo ?? collect())->isNotEmpty())
                <p x-show="estadoInicial === 'PENDIENTE'" class="text-xs text-slate-500">Los productos utilizados se registran después de iniciar la atención.</p>
                <div class="grid gap-2 sm:grid-cols-2">
                    <label class="text-sm">Producto utilizado
                        <select name="producto_usado" :disabled="tipoAtencion !== 'ESTETICA' || estadoInicial === 'PENDIENTE'" class="mt-1 block w-full rounded-lg border border-slate-200 p-2">
                            <option value="">Seleccionar si corresponde</option>
                            @foreach ($productosConsumo as $producto)
                                <option value="{{ $producto->id_producto }}" @selected(old('producto_usado') == $producto->id_producto)>{{ $producto->nombre }}</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="text-sm">Cantidad
                        <input type="number" step="0.01" min="0.01" name="cantidad_usada" :disabled="tipoAtencion !== 'ESTETICA' || estadoInicial === 'PENDIENTE'" value="{{ old('cantidad_usada') }}" class="mt-1 block w-full rounded-lg border border-slate-200 p-2">
                    </label>
                </div>
            @endif
        </div>

        {{-- PASO 3: SERVICIOS APLICADOS Y CARGOS --}}
        <div class="bg-white rounded-xl border border-slate-200/80 shadow-xs p-6 space-y-4">
            <div class="flex items-center justify-between border-b border-slate-100 pb-2">
                <div>
                    <h2 class="text-base font-bold text-slate-900">3. Servicios de la Atención <x-cu-marker code="CU32" /></h2>
                    <p class="text-xs text-slate-500">Detalle los servicios que componen esta atención para la facturación.</p>
                </div>
                <button type="button" @click="agregarServicio()" class="inline-flex items-center gap-1.5 px-3 py-1.5 bg-slate-900 hover:bg-slate-800 text-white text-xs font-semibold rounded-lg transition-colors">
                    <svg class="w-3.5 h-3.5" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                        <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4" />
                    </svg>
                    <span>Agregar Fila</span>
                </button>
            </div>

            <div class="space-y-3">
                @if (!$cita && $promociones->isNotEmpty())
                    <label class="block text-sm font-semibold">Aplicar una promoción <x-cu-marker code="CU25" />
                        <select name="id_promocion" x-model="idPromocion" class="mt-1 block w-full rounded border p-2">
                            <option value="">Seleccionar servicios individualmente</option>
                            @foreach($promociones as $promocion)
                                <option value="{{ $promocion->id_paquete }}">{{ $promocion->nombre }} · Bs {{ number_format($promocion->totalPromocionCentavos() / 100, 2) }}</option>
                            @endforeach
                        </select>
                    </label>
                @endif
                <div x-show="!idPromocion" class="space-y-3">
                <template x-for="(row, index) in serviciosRows" :key="index">
                    <div class="grid grid-cols-2 gap-3 items-center p-3 sm:grid-cols-12 border border-slate-100 rounded-xl bg-slate-50/50">
                        <div class="col-span-2 min-w-0 sm:col-span-5">
                            <label class="block text-[11px] font-semibold text-slate-500 mb-0.5">Servicio *</label>
                            <select :disabled="!!idPromocion" :name="'servicios[' + index + '][id_servicio]'" x-model="row.id_servicio" @change="actualizarPrecio(index)" required class="w-full text-xs px-2.5 py-1.5 border border-slate-200 rounded-lg bg-white">
                                <option value="">Seleccione servicio...</option>
                                <template x-for="srv in catalogoServicios.filter(s => tipoAtencion !== 'ESTETICA' || s.categoria === 'ESTETICA')" :key="srv.id_servicio">
                                    <option :value="srv.id_servicio" x-text="srv.nombre"></option>
                                </template>
                            </select>
                        </div>

                        <div class="min-w-0 sm:col-span-2">
                            <label class="block text-[11px] font-semibold text-slate-500 mb-0.5">Cant.</label>
                            <input type="number" :disabled="!!idPromocion" :name="'servicios[' + index + '][cantidad]'" x-model.number="row.cantidad" min="1" step="1" required class="w-full text-xs px-2.5 py-1.5 border border-slate-200 rounded-lg bg-white">
                        </div>

                        <div class="min-w-0 sm:col-span-2">
                            <label class="block text-[11px] font-semibold text-slate-500 mb-0.5">Precio Unit.</label>
                            <p class="font-mono text-xs font-semibold text-slate-800 py-1.5" x-text="'Bs. ' + (parseFloat(row.precio || 0)).toFixed(2)"></p>
                        </div>

                        <div class="min-w-0 sm:col-span-2">
                            <label class="block text-[11px] font-semibold text-slate-500 mb-0.5">Descuento</label>
                            <input type="number" :disabled="!!idPromocion" :name="'servicios[' + index + '][descuento]'" x-model.number="row.descuento" min="0" step="0.01" class="w-full text-xs px-2.5 py-1.5 border border-slate-200 rounded-lg bg-white">
                        </div>

                        @if ($ejecutores->isNotEmpty())
                            <label class="col-span-2 min-w-0 text-xs font-semibold sm:col-span-12">Profesional que realizó el servicio
                                <select required :name="'servicios[' + index + '][id_profesional_ejecutor]'" class="mt-1 block w-full rounded border p-2">
                                    <option value="">Selecciona un integrante</option>
                                    <template x-for="ejecutor in ejecutores.filter(p => p.servicios.map(Number).includes(Number(row.id_servicio)))" :key="ejecutor.id">
                                        <option :value="ejecutor.id" x-text="ejecutor.nombre"></option>
                                    </template>
                                </select>
                            </label>
                        @endif
                        <div class="text-right sm:col-span-1 sm:pt-4">
                            <button type="button" @click="quitarServicio(index)" class="p-1.5 text-slate-400 hover:text-rose-600 rounded-lg hover:bg-white" title="Quitar">
                                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor">
                                    <path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M19 7l-.867 12.142A2 2 0 0116.138 21H7.862a2 2 0 01-1.995-1.858L5 7m5 4v6m4-6v6m1-10V4a1 1 0 00-1-1h-4a1 1 0 00-1 1v3M4 7h16" />
                                </svg>
                            </button>
                        </div>
                    </div>
                </template>
                </div>
            </div>

            {{-- Resumen Total en Tiempo Real --}}
            <div class="flex items-center justify-between pt-3 border-t border-slate-100">
                <span class="text-sm font-semibold text-slate-700">Total Estimado de la Atención:</span>
                <span class="text-xl font-bold font-mono text-indigo-600" x-text="'Bs. ' + calcularTotal().toFixed(2)"></span>
            </div>
        </div>

        {{-- PASO 4: OBSERVACIONES Y CIERRE --}}
        <div class="bg-white rounded-xl border border-slate-200/80 shadow-xs p-6 space-y-4">
            <h2 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-2">4. Observaciones y Recomendaciones <x-cu-marker code="CU34" /></h2>

            <div class="grid grid-cols-1 sm:grid-cols-2 gap-4">
                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Observaciones Internas</label>
                    <textarea name="observaciones" rows="2" placeholder="Comportamiento del paciente, detalles técnicos..." class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500"></textarea>
                </div>

                <div>
                    <label class="block text-xs font-semibold text-slate-700 mb-1">Recomendaciones para el Propietario</label>
                    <textarea name="recomendaciones" rows="2" placeholder="Cuidados posteriores, dieta, pauta de medicación..." class="w-full text-sm px-3 py-2 border border-slate-200 rounded-lg focus:ring-2 focus:ring-indigo-500"></textarea>
                </div>
            </div>

            <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-3">
                <a href="{{ route('atenciones.index') }}" data-modal-close class="px-4 py-2 border border-slate-200 text-slate-700 text-sm font-medium rounded-xl hover:bg-slate-50 transition-colors">
                    Cancelar
                </a>
                <button type="submit" class="px-5 py-2.5 bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold rounded-xl shadow-xs transition-colors">
                    Guardar Atención
                </button>
            </div>
        </div>
    </form>
</div>
@endsection
