@extends('layouts.app')

@section('title', 'Suscripciones a Planes — La Petdiatría')

@section('content')
<div class="space-y-6" x-data="{
    modalNuevaSuscripcion: @js(old('id_propietario') !== null || $renovacion || $propuestaAnterior || $nuevoPaquete)
}">
    @include('catalogos.mensajes')
    <!-- Header -->
    <div class="flex flex-col md:flex-row md:items-center justify-between gap-4 bg-white p-6 rounded-2xl border border-slate-100 shadow-xs">
        <div>
            <div class="flex items-center gap-2 text-sm text-slate-500 mb-1">
                @if($admin)
                <a href="{{ route('paquetes.index') }}" class="hover:text-indigo-600 transition-colors">Paquetes</a>
                <svg class="w-4 h-4 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M9 5l7 7-7 7"/></svg>
                @endif
                <span class="text-slate-800 font-medium">Suscripciones</span>
            </div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Suscripciones de Pacientes</h1>
            <p class="text-sm text-slate-500">Monitoreo de membresías contratadas, vigencias y control de asistencias consumidas vs disponibles</p>
        </div>
        <div class="flex items-center gap-3">
            @if($admin)
            <a href="{{ route('paquetes.index') }}" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl border border-slate-200 text-sm font-semibold text-slate-700 bg-white hover:bg-slate-50 transition-colors shadow-xs">
                <svg class="w-4 h-4 text-slate-500" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M10 19l-7-7m0 0l7-7m-7 7h18"/></svg>
                Volver a Paquetes
            </a>
            @endif
            @if($puedeProponer && $paquetesDisponibles->isNotEmpty())
            <button type="button" @click="modalNuevaSuscripcion = true" class="inline-flex items-center gap-2 px-4 py-2.5 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold shadow-xs hover:shadow transition-all">
                <svg class="w-4 h-4" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M12 4v16m8-8H4"/></svg>
                Registrar propuesta
            </button>
            @endif
        </div>
    </div>

    @if($puedeProponer && $paquetesDisponibles->isEmpty())
        <div role="status" class="space-y-2 rounded-xl border border-amber-200 bg-amber-50 p-4 text-sm text-amber-900">
            <p class="font-semibold">No hay planes de suscripción disponibles.</p>
            <p>Para registrar una propuesta se necesita un plan semanal o quincenal con un servicio de baño activo.</p>
            @if($puedeConfigurarPlan)
                <a href="{{ route('paquetes.create', ['suscripcion' => 1]) }}" class="font-semibold underline">Configurar plan de suscripción</a>
            @else
                <p>Solicita a administración que habilite un plan.</p>
            @endif
        </div>
    @endif

    <!-- Barra de Filtros -->
    <div class="bg-white p-4 rounded-2xl border border-slate-100 shadow-xs">
        <form method="GET" action="{{ route('paquetes.suscripciones') }}" class="flex flex-col md:flex-row gap-3">
            <div class="relative flex-1">
                <svg class="w-5 h-5 absolute left-3.5 top-1/2 -translate-y-1/2 text-slate-400" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M21 21l-6-6m2-5a7 7 0 11-14 0 7 7 0 0114 0z"/></svg>
                <input type="text" name="search" value="{{ request('search') }}" placeholder="Buscar por paciente, propietario o nombre del plan..." class="w-full pl-10 pr-4 py-2 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600">
            </div>
            <div class="w-full md:w-56">
                <select name="id_paquete" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600">
                    <option value="">Todos los Paquetes</option>
                    @foreach($paquetesFiltro as $pkg)
                        <option value="{{ $pkg->id_paquete }}" {{ request('id_paquete') == $pkg->id_paquete ? 'selected' : '' }}>
                            {{ $pkg->nombre }}
                        </option>
                    @endforeach
                </select>
            </div>
            <div class="w-full md:w-40">
                <select name="estado" class="w-full px-3 py-2 rounded-xl border border-slate-200 text-sm focus:outline-none focus:ring-2 focus:ring-indigo-500/20 focus:border-indigo-600">
                    <option value="">Todos los Estados</option>
                    <option value="ACTIVO" @selected(request('estado') === 'ACTIVO')>Activa</option>
                    @foreach(['PENDIENTE_PAGO' => 'Pendiente de pago', 'PROGRAMADA' => 'Programada', 'COMPLETADA' => 'Completada', 'VENCIDA' => 'Vencida', 'RECUPERACION' => 'En recuperación', 'DESCARTADA' => 'Descartada'] as $codigo => $etiqueta)
                        <option value="{{ $codigo }}" @selected(request('estado') === $codigo)>{{ $etiqueta }}</option>
                    @endforeach
                    <option value="CANCELADO" {{ request('estado') === 'CANCELADO' ? 'selected' : '' }}>Cancelado</option>
                    <option value="FINALIZADO" {{ request('estado') === 'FINALIZADO' ? 'selected' : '' }}>Finalizado</option>
                </select>
            </div>
            <div class="flex items-center gap-2">
                <button type="submit" class="px-4 py-2 bg-slate-800 hover:bg-slate-900 text-white rounded-xl text-sm font-medium transition-colors">
                    Filtrar
                </button>
                @if(request('search') || request('id_paquete') || request('estado'))
                    <a href="{{ route('paquetes.suscripciones') }}" class="px-4 py-2 bg-slate-100 hover:bg-slate-200 text-slate-600 rounded-xl text-sm font-medium transition-colors">
                        Limpiar
                    </a>
                @endif
            </div>
        </form>
    </div>

    <!-- Tabla de Suscripciones -->
    <div class="bg-white rounded-2xl border border-slate-100 shadow-xs overflow-hidden">
        @if($suscripciones->isEmpty())
            <x-empty-state 
                title="No se encontraron suscripciones" 
                description="Las propuestas y contrataciones aparecerán aquí."
                actionLabel="Asignar Suscripción"
                actionUrl="#"
                @click.prevent="modalNuevaSuscripcion = true"
            />
        @else
            <div class="overflow-x-auto">
                <table class="w-full text-left text-sm text-slate-600">
                    <thead class="bg-slate-50/75 border-b border-slate-100 text-xs font-semibold text-slate-500 uppercase tracking-wider">
                        <tr>
                            <th class="py-3 px-4">Paciente & Propietario</th>
                            <th class="py-3 px-4">Plan / Paquete</th>
                            <th class="py-3 px-4">Vigencia</th>
                            <th class="py-3 px-4 w-64">Progreso de Asistencias</th>
                            <th class="py-3 px-4 text-center">Estado</th>
                            <th class="py-3 px-4 text-right">Acción</th>
                        </tr>
                    </thead>
                    <tbody class="divide-y divide-slate-100">
                        @foreach($suscripciones as $sub)
                            <tr class="hover:bg-slate-50/50 transition-colors">
                                <td class="py-3.5 px-4">
                                    <div class="flex items-center gap-3">
                                        <div class="w-9 h-9 rounded-xl bg-violet-50 border border-violet-100 flex items-center justify-center text-violet-600 font-bold text-sm">
                                            {{ strtoupper(substr($sub->paciente->nombre ?? 'P', 0, 1)) }}
                                        </div>
                                        <div>
                                            <span class="font-bold text-slate-900 block">{{ $sub->paciente->nombre ?? 'Paciente' }}</span>
                                            <span class="text-xs text-slate-400">
                                                Propietario: {{ $sub->paciente->propietario->persona->nombre ?? '—' }} {{ $sub->paciente->propietario->persona->apellido1 ?? '' }}
                                            </span>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <span class="font-semibold text-slate-800 block">{{ $sub->paquete->nombre }}</span>
                                    <span class="text-xs text-indigo-600 font-mono font-medium">Bs. {{ number_format($sub->precio_final ?? $sub->paquete->precio, 2) }}</span>
                                </td>
                                <td class="py-3.5 px-4 text-xs">
                                    <div class="space-y-0.5">
                                        <p class="text-slate-700">Inicio: <span class="font-medium">{{ \Carbon\Carbon::parse($sub->fecha_inicio)->format('d/m/Y') }}</span></p>
                                        <p class="text-slate-400">Fin: <span class="font-medium">{{ $sub->fecha_fin ? \Carbon\Carbon::parse($sub->fecha_fin)->format('d/m/Y') : 'Indefinido' }}</span></p>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4">
                                    <div class="space-y-1.5">
                                        <div class="flex items-center justify-between text-xs">
                                            <span class="font-semibold text-slate-700">{{ $sub->asistencias_consumidas }} de {{ $sub->total_asistencias }} sesiones</span>
                                            <span class="font-mono text-slate-500 font-medium">{{ $sub->porcentaje_consumido }}%</span>
                                        </div>
                                        <div class="w-full h-2 bg-slate-100 rounded-full overflow-hidden">
                                            <div 
                                                class="h-full rounded-full transition-all duration-500 {{ $sub->porcentaje_consumido >= 100 ? 'bg-amber-500' : 'bg-indigo-600' }}"
                                                style="width: {{ $sub->porcentaje_consumido }}%"
                                            ></div>
                                        </div>
                                    </div>
                                </td>
                                <td class="py-3.5 px-4 text-center">
                                    @if(in_array($sub->estado, ['ACTIVO', 'ACTIVA'], true))
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-emerald-50 text-emerald-700 border border-emerald-200">
                                            Activa
                                        </span>
                                    @elseif($sub->estado === 'FINALIZADO')
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-blue-50 text-blue-700 border border-blue-200">
                                            Finalizada
                                        </span>
                                    @else
                                        <span class="inline-flex items-center px-2 py-0.5 rounded-full text-xs font-medium bg-slate-100 text-slate-600 border border-slate-200">
                                            {{ $sub->estado }}
                                        </span>
                                    @endif
                                </td>
                                <td class="py-3.5 px-4 text-right">
                                    @if($puedeProponer && $sub->arquitectura_imp01)
                                        <a class="text-indigo-700 underline" href="{{ route('paquetes.suscripciones.show', $sub) }}">Ver condiciones</a>
                                        @if($sub->fecha_pago)
                                            <a class="text-indigo-700 underline" href="{{ route('paquetes.suscripciones', ['renovar' => $sub->getKey()]) }}">Renovar</a>
                                        @endif
                                    @elseif($admin && ! $sub->arquitectura_imp01 && $sub->estado === 'ACTIVO')
                                        <form action="{{ route('paquetes.suscripciones.cancelar', $sub) }}" method="POST" onsubmit="return confirm('¿Deseas cancelar esta suscripción?')" class="inline">
                                            @csrf
                                            <button type="submit" class="px-2.5 py-1 text-rose-600 hover:text-rose-800 text-xs font-semibold hover:bg-rose-50 rounded-lg transition-colors">
                                                Cancelar
                                            </button>
                                        </form>
                                    @else
                                        <span class="text-xs text-slate-400 italic">Sin acciones</span>
                                    @endif
                                </td>
                            </tr>
                        @endforeach
                    </tbody>
                </table>
            </div>

            @if($suscripciones->hasPages())
                <div class="p-4 border-t border-slate-100">
                    {{ $suscripciones->links() }}
                </div>
            @endif
        @endif
    </div>

    @if($puedeProponer && $paquetesDisponibles->isNotEmpty())
    <!-- Modal Nueva Suscripción -->
    <div x-show="modalNuevaSuscripcion" class="fixed inset-0 z-50 overflow-y-auto" style="display: none;" x-cloak>
        <div class="fixed inset-0 bg-slate-900/40 backdrop-blur-xs transition-opacity" @click="modalNuevaSuscripcion = false"></div>
        <div class="flex min-h-full items-center justify-center p-4">
            <div class="relative w-full max-w-lg rounded-2xl bg-white p-6 shadow-xl border border-slate-100">
                <div class="flex items-center justify-between pb-4 border-b border-slate-100">
                    <h3 class="text-lg font-bold text-slate-900">Registrar propuesta de suscripción</h3>
                    <button type="button" @click="modalNuevaSuscripcion = false" class="text-slate-400 hover:text-slate-500">
                        <svg class="w-5 h-5" fill="none" viewBox="0 0 24 24" stroke="currentColor"><path stroke-linecap="round" stroke-linejoin="round" stroke-width="2" d="M6 18L18 6M6 6l12 12"/></svg>
                    </button>
                </div>
                @php
                    $inicial = [
                        'propietario' => (string) old('id_propietario', ($propuestaAnterior ?? $renovacion)?->id_propietario),
                        'paciente' => (string) old('id_paciente', ($propuestaAnterior ?? $renovacion)?->id_paciente),
                        'paquete' => (string) old('id_paquete', ($propuestaAnterior ?? $renovacion)?->id_paquete ?? $nuevoPaquete?->getKey()),
                        'inicio' => (string) old('inicio', $propuestaAnterior?->inicio_programado
                            ? str_replace(' ', 'T', substr($propuestaAnterior->inicio_programado, 0, 16)) : ''),
                        'agenda' => (object) old('agenda', []),
                        'manual' => (bool) old('precio_manual', $propuestaAnterior?->precio_manual ?? false),
                        'importe' => (string) old('precio_final', $propuestaAnterior?->precio_final),
                    ];
                @endphp
                <form action="{{ route('paquetes.suscripciones.store') }}" method="POST" class="mt-4 space-y-4 catalogo-revision"
                    x-data="propuestaSuscripcion(@js($propietarios), @js($planes), @js(route('paquetes.suscripciones.agenda', absolute: false)), @js($inicial))">
                    @csrf
                    @if($renovacion || $propuestaAnterior?->id_suscripcion_anterior || old('id_suscripcion_anterior'))
                        <input type="hidden" name="id_suscripcion_anterior" value="{{ old('id_suscripcion_anterior', $propuestaAnterior?->id_suscripcion_anterior ?? $renovacion?->getKey()) }}">
                    @endif
                    @if($propuestaAnterior)
                        <p>Se guardará una propuesta nueva. La propuesta anterior conservará sus fechas registradas.</p>
                    @endif
                    @if($renovacion)
                        <p>Período anterior {{ $renovacion->fecha_inicio }} a {{ $renovacion->fecha_fin }} · Bs {{ $renovacion->precio_final }}</p>
                        <p class="text-sm text-slate-600">Baño unitario anterior Bs {{ $renovacion->precio_banio }} · descuento {{ $renovacion->descuento_porcentaje }}%</p>
                    @endif
                    <label class="block">Propietario
                        <select x-buscable="propietario" data-buscar-etiqueta="Propietario" name="id_propietario" required x-model="propietario" @change="paciente = ''; limpiarAgenda()">
                            <option value="">Seleccionar propietario</option>
                            @foreach($propietarios as $id => $propietario)
                                <option value="{{ $id }}">{{ $propietario['nombre'] }} (#{{ $id }})</option>
                            @endforeach
                        </select>
                    </label>
                    <label class="block">Mascota
                        <select x-buscable="paciente" data-buscar-etiqueta="Paciente o mascota" name="id_paciente" required x-model="paciente" @change="limpiarAgenda()" :disabled="!propietario">
                            <option value="">Seleccionar mascota</option>
                            <template x-for="opcion in mascotas" :key="opcion.id">
                                <option :value="opcion.id" x-text="opcion.nombre"></option>
                            </template>
                        </select>
                    </label>
                    <template x-if="mascota?.impedimento">
                        <p class="text-amber-800" role="status">
                            <span x-text="mascota.impedimento"></span>
                            <a :href="mascota.ficha" class="underline">Abrir ficha de la mascota</a>
                        </p>
                    </template>
                    @if($inicial['paquete'] !== '' && ! $paquetesDisponibles->has($inicial['paquete']))
                        <p role="status" class="text-amber-800">El plan anterior ya no está disponible. Selecciona otro para continuar.</p>
                    @endif
                    <label class="block">Paquete de baños
                        <select name="id_paquete" required x-model="paquete" @change="limpiarAgenda()">
                            <option value="">Seleccionar paquete</option>
                            @foreach($paquetesDisponibles as $pkg)
                                <option value="{{ $pkg->getKey() }}">{{ $pkg->nombre }} · {{ $planes[$pkg->getKey()]['sesiones'] }} sesiones</option>
                            @endforeach
                        </select>
                    </label>
                    <p x-show="mascota && !mascota.impedimento && plan && !cotizacion" class="text-amber-800">El paquete carece de una tarifa válida para la especie.</p>
                    <template x-if="cotizacion">
                        <dl class="grid grid-cols-2 gap-1 rounded-xl bg-slate-50 p-3 text-sm">
                            <dt>Baño unitario</dt><dd x-text="'Bs ' + dinero(cotizacion.unitario)"></dd>
                            <dt>Sesiones</dt><dd x-text="cotizacion.sesiones"></dd>
                            <dt>Subtotal</dt><dd x-text="'Bs ' + dinero(cotizacion.subtotal)"></dd>
                            <dt>Descuento</dt><dd x-text="cotizacion.descuento + '% · Bs ' + dinero(cotizacion.subtotal - cotizacion.total)"></dd>
                            <dt>Precio automático</dt><dd x-text="'Bs ' + dinero(cotizacion.total)"></dd>
                        </dl>
                    </template>
                    <input type="hidden" name="precio_manual" :value="manual ? 1 : 0">
                    <div x-show="!!cotizacion">
                        <label class="block">Importe final (Bs)
                            <input type="number" name="precio_final" min="0.01" max="99999999.99" step="0.01"
                                :value="manual ? importe : (cotizacion ? dinero(cotizacion.total) : '')"
                                @input="manual = true; importe = $event.target.value" :required="manual && !!cotizacion"
                                :disabled="!cotizacion">
                        </label>
                        <button type="button" x-show="manual" @click="manual = false; importe = ''" class="text-indigo-700 underline">Volver al precio automático</button>
                        <p x-show="manual" class="text-sm text-slate-600">Importe manual conservado. Revíselo si cambia la mascota o el paquete.</p>
                    </div>
                    <label class="block">Primera sesión
                        <input name="inicio" type="datetime-local" x-model="inicio" @change="limpiarAgenda()" required>
                    </label>
                    <button type="button" class="accion secundaria" @click="consultarAgenda($el.form)" :disabled="!cotizacion || !inicio || consultando">
                        Consultar disponibilidad por sesión
                    </button>
                    <p x-show="consultando" role="status">Consultando horarios…</p>
                    <p x-show="errorAgenda" x-text="errorAgenda" role="alert"></p>
                    <template x-for="turno in turnos" :key="turno.numero">
                        <section class="rounded-xl bg-slate-50 p-3 space-y-2">
                            <h4 x-text="'Sesión ' + turno.numero + ' · ' + turno.inicio.replace('T', ' ')"></h4>
                            <p x-show="turno.asignado" x-text="turno.asignado"></p>
                            <p x-show="turno.mensaje" x-text="turno.mensaje" class="text-amber-800"></p>
                            <template x-if="turno.profesionales.length">
                                <label>Profesional de esta sesión
                                    <select @change="elegirTurno(turno.numero, { id_profesional: $event.target.value }, $el.form)">
                                        <option value="" :selected="!agenda[turno.numero]?.id_profesional">Asignar automáticamente</option>
                                        <template x-for="p in turno.profesionales" :key="p.id">
                                            <option :value="p.id" :selected="agenda[turno.numero]?.id_profesional == p.id" x-text="p.nombre"></option>
                                        </template>
                                    </select>
                                </label>
                            </template>
                            <template x-for="opcion in turno.alternativas" :key="opcion.inicio + ':' + opcion.id">
                                <button type="button" class="text-indigo-700 underline mr-3" :disabled="consultando"
                                    @click="elegirTurno(turno.numero, { inicio: opcion.inicio, id_profesional: opcion.id }, $el.form)"
                                    x-text="opcion.inicio.replace('T', ' ') + ' · ' + opcion.nombre"></button>
                            </template>
                        </section>
                    </template>
                    <template x-for="numero in Object.keys(agenda)" :key="numero">
                        <div>
                            <input type="hidden" :name="'agenda[' + numero + '][inicio]'" :value="agenda[numero].inicio ?? ''">
                            <input type="hidden" :name="'agenda[' + numero + '][id_profesional]'" :value="agenda[numero].id_profesional ?? ''">
                        </div>
                    </template>
                    <div class="pt-4 border-t border-slate-100 flex items-center justify-end gap-3">
                        <button type="button" @click="modalNuevaSuscripcion = false" class="px-4 py-2 rounded-xl border border-slate-200 text-sm font-medium text-slate-600 hover:bg-slate-50">
                            Cancelar
                        </button>
                        <button type="submit" :disabled="!cotizacion || consultando || turnos.some(turno => turno.mensaje)" class="px-4 py-2 rounded-xl bg-indigo-600 hover:bg-indigo-700 text-white text-sm font-semibold shadow-xs">
                            Guardar propuesta
                        </button>
                    </div>
                </form>
            </div>
        </div>
    </div>
    @endif
</div>
@endsection
