@extends('layouts.app')

@section('title', 'Registrar Cobro — La Petdiatría')

@section('content')
    <div class="max-w-4xl mx-auto space-y-6" x-data="{
        atenciones: {{ Js::from($atencionesPendientes->map(fn($a) => [
            'id_atencion' => $a->id_atencion,
            'paciente_nombre' => $a->paciente?->nombre ?? 'Paciente',
            'propietario_nombre' => $a->paciente?->propietario?->persona ? ($a->paciente->propietario->persona->nombre . ' ' . $a->paciente->propietario->persona->apellido1) : 'Sin Propietario',
            'propietario_id' => $a->paciente?->id_propietario,
            'total' => (float) $a->saldo_pendiente,
            'servicios' => $a->atencionServicios->map(fn($s) => $s->servicio?->nombre ?? 'Servicio')->implode(', ')
        ])) }},
        idAtencion: @js($atencionSeleccionada?->id_atencion ?? request('id_atencion', '')),
        idPropietario: @js($atencionSeleccionada?->paciente?->id_propietario ?? ''),
        montoBase: {{ (float) ($atencionSeleccionada?->saldo_pendiente ?? ($cargoSeleccionado?->saldoCentavos() ?? 0) / 100) }},
        descuento: 0,
        efectivoRecibido: 0,
        segundoMetodo: @js((string) old('id_segundo_metodo', '')),
        montoSegundoMetodo: @js(old('monto_segundo_metodo', '')),
        idMetodoPago: @js((string) ($metodosPago->first()?->id_metodo_pago ?? 'paypal')),
        idEfectivo: @js((string) ($metodosPago->first(fn ($m) => str_contains(strtoupper($m->nombre), 'EFECTIVO'))?->id_metodo_pago ?? '')),
        paypalConfigurado: @js($paypalConfigurado),
        tasa: @js((float) $paypalTipoCambio),
        get esPaypal() { return this.idMetodoPago === 'paypal'; },
        
        init() {
            if (this.idAtencion) {
                this.seleccionarAtencion(this.idAtencion);
            }
        },

        seleccionarAtencion(id) {
            const atencion = this.atenciones.find(a => a.id_atencion == id);
            if (atencion) {
                this.montoBase = atencion.total;
                this.idPropietario = atencion.propietario_id;
            }
        },

        get totalFinal() {
            return Math.max(0, this.montoBase - (parseFloat(this.descuento) || 0));
        },

        get cambio() {
            const recibido = parseFloat(this.efectivoRecibido) || 0;
            return Math.max(0, recibido - (this.totalFinal - (Number(this.montoSegundoMetodo) || 0)));
        }
    }">

        <!-- Encabezado con breadcrumb -->
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <div class="flex items-center gap-2 text-xs text-slate-400">
                    <a href="{{ route('caja.index') }}" class="hover:text-primary-600 transition-colors">Caja y Cobros</a>
                    <span>/</span>
                    <span class="text-slate-600 font-medium">Registrar Cobro</span>
                </div>
                <h1 class="text-2xl font-bold tracking-tight text-slate-900 mt-1">Registrar Cobro en Caja <x-cu-marker code="CU16" /></h1>
            </div>
            <div class="flex flex-wrap items-center gap-2">
            <a href="{{ route('caja.paypal.create', $atencionSeleccionada ? ['id_atencion' => $atencionSeleccionada->id_atencion] : []) }}"
                :href="idAtencion ? {{ Js::from(route('caja.paypal.create')) }} + '?id_atencion=' + encodeURIComponent(idAtencion) : {{ Js::from(route('caja.paypal.create')) }}"
                class="focus-ring inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 hover:bg-slate-50">
                <i data-lucide="history" class="size-4" aria-hidden="true"></i>
                Historial de PayPal
            </a>
            <a
                href="{{ route('caja.index') }}"
                class="inline-flex items-center gap-1.5 rounded-xl border border-slate-200 bg-white px-3.5 py-2 text-xs font-semibold text-slate-700 shadow-2xs hover:bg-slate-50 transition-colors"
            >
                <i data-lucide="arrow-left" class="size-4 text-slate-400"></i>
                <span>Volver a Caja</span>
            </a>
            </div>
        </div>

        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-white p-4 text-sm text-rose-700" role="alert">
                {{ $errors->first() }}
                @if (old('id_atencion') && $errors->has('monto'))
                    <a href="{{ route('caja.paypal.create', ['id_atencion' => (int) old('id_atencion')]) }}" class="focus-ring ml-1 font-semibold underline">Ver operaciones de esta atención</a>
                @endif
            </div>
        @endif

        <form method="GET" action="{{ route('caja.cobro') }}" class="my-4 grid gap-3 rounded-xl bg-white p-4 sm:grid-cols-3">
        <input name="buscar_atencion" value="{{ request('buscar_atencion') }}" placeholder="Buscar atención por número o mascota" class="rounded border p-2">
        <input name="buscar_propietario" value="{{ request('buscar_propietario') }}" placeholder="Buscar propietario por nombre o CI" class="rounded border p-2"><button class="rounded bg-slate-800 p-2 text-white">Buscar</button>
        </form>
        <div class="my-3">{{ $paginaAtenciones->links() }} {{ $propietarios->links() }}</div>
        <form action="{{ route('caja.cobro.store') }}" :action="esPaypal ? {{ Js::from(route('caja.paypal.store')) }} : {{ Js::from(route('caja.cobro.store')) }}" method="POST" class="space-y-6">
            @csrf<input type="hidden" name="clave_operacion" value="{{ old('clave_operacion', (string)\Illuminate\Support\Str::uuid()) }}">
            @if($cargoSeleccionado)
                <input type="hidden" name="id_cargo" value="{{ $cargoSeleccionado->id_cargo }}">
                <p class="rounded border bg-white p-3">Cargo #{{ $cargoSeleccionado->id_cargo }} · {{ $cargoSeleccionado->concepto }} · Saldo Bs {{ number_format($cargoSeleccionado->saldoCentavos() / 100, 2) }}</p>
            @else
                <label x-show="!idAtencion && !esPaypal" class="block rounded border bg-white p-3 text-sm">
                    <input type="checkbox" name="es_anticipo" value="1" :disabled="!!idAtencion || esPaypal" @checked(old('es_anticipo', request()->boolean('anticipo')))>
                    Registrar como anticipo del propietario <x-cu-marker code="CU17" />
                </label>
            @endif

            

            <div class="grid grid-cols-1 md:grid-cols-3 gap-6">
                <!-- Columna Izquierda / Central: Selección y datos del cobro (2 cols) -->
                <div class="md:col-span-2 space-y-6">

                    <!-- Tarjeta: Origen del Cobro -->
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs">
                        <div class="flex items-center gap-3 pb-4 border-b border-slate-100">
                            <div class="flex size-9 items-center justify-center rounded-xl bg-primary-50 text-primary-600">
                                <i data-lucide="stethoscope" class="size-5"></i>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-slate-900">Origen de la Liquidación</h3>
                                <p class="text-xs text-slate-500">Selecciona la atención pendiente o el cliente a cobrar</p>
                            </div>
                        </div>

                        <div class="mt-5 space-y-4">
                            <!-- Selector de Atención Pendiente -->
                            <div>
                                <label for="id_atencion" class="block text-xs font-semibold text-slate-700 mb-1">
                                    Atención Pendiente de Cobro (opcional)
                                </label>
                                <select
                                    id="id_atencion"
                                    name="id_atencion" @disabled($cargoSeleccionado)
                                    x-model="idAtencion"
                                    :required="esPaypal"
                                    @change="seleccionarAtencion($event.target.value)"
                                    class="w-full rounded-xl border border-slate-200 bg-slate-50/50 p-2.5 text-xs text-slate-800 focus-ring"
                                >
                                    <option value="">-- Cobro libre o sin atención vinculada --</option>
                                    @foreach ($atencionesPendientes as $aten)
                                        <option value="{{ $aten->id_atencion }}" {{ ($atencionSeleccionada?->id_atencion == $aten->id_atencion) ? 'selected' : '' }}>
                                            #{{ $aten->id_atencion }} · {{ $aten->paciente?->nombre }} ({{ $aten->paciente?->propietario?->persona?->nombre }}) — Saldo: Bs {{ number_format((float)$aten->saldo_pendiente, 2) }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            <!-- Selector de Propietario / Cliente -->
                            <div>
                                <label for="id_propietario" class="block text-xs font-semibold text-slate-700 mb-1">
                                    Cliente / Propietario <span class="text-slate-400 font-normal">(asociar a cuenta corriente)</span>
                                </label>
                                <select x-buscable="idPropietario" data-buscar-etiqueta="Propietario"
                                    id="id_propietario"
                                    name="id_propietario" :required="!idAtencion && @js(!$cargoSeleccionado)"
                                    x-model="idPropietario"
                                    :disabled="esPaypal && !!idAtencion"
                                    class="w-full rounded-xl border border-slate-200 bg-slate-50/50 p-2.5 text-xs text-slate-800 focus-ring"
                                >
                                    <option value="">-- Selecciona un propietario registrado --</option>
                                    @foreach ($propietarios as $prop)
                                        <option value="{{ $prop->id_persona }}">
                                            {{ $prop->persona?->nombre }} {{ $prop->persona?->apellido1 }} · CI: {{ $prop->persona?->documento ?? 'S/D' }}
                                        </option>
                                    @endforeach
                                </select>
                            </div>

                            @if($atencionSeleccionada)
                            <div class="rounded border p-3 text-sm"><p>Importe antes de descuentos registrados: Bs {{ number_format((float)$atencionSeleccionada->total_final + $atencionSeleccionada->descuentos_cobro,2) }}</p><p>Descuentos registrados: Bs {{ number_format($atencionSeleccionada->descuentos_cobro,2) }}</p><p>Pagado: Bs {{ number_format($atencionSeleccionada->total_pagado,2) }}. Saldo: Bs {{ number_format($atencionSeleccionada->saldo_pendiente,2) }}</p>
                            @foreach($atencionSeleccionada->pagoAtencions as $aplicacion)<p>Recibo #{{ $aplicacion->id_pago }}: Bs {{ number_format((float)$aplicacion->monto_aplicado,2) }} — {{ $aplicacion->pago?->estado }} @if($aplicacion->descuento_aplicado !== null) · Descuento Bs {{ number_format((float)$aplicacion->descuento_aplicado,2) }} @else · Descuento histórico no reconstruido @endif</p>@endforeach</div>
                            @endif
                            <!-- Resumen si hay atención seleccionada -->
                            @if ($atencionSeleccionada)
                                <div x-show="idAtencion == @js($atencionSeleccionada->id_atencion)" class="rounded-xl bg-slate-50 p-4 border border-slate-100 space-y-2">
                                    <p class="text-xs font-bold uppercase tracking-wider text-slate-500">Detalle de la Atención #{{ $atencionSeleccionada->id_atencion }}</p>
                                    <div class="grid grid-cols-2 gap-2 text-xs">
                                        <div>
                                            <span class="text-slate-400">Paciente:</span>
                                            <span class="font-semibold text-slate-800 ml-1">{{ $atencionSeleccionada->paciente?->nombre }}</span>
                                        </div>
                                        <div>
                                            <span class="text-slate-400">Propietario:</span>
                                            <span class="font-semibold text-slate-800 ml-1">{{ $atencionSeleccionada->paciente?->propietario?->persona?->nombre ?? 'N/A' }}</span>
                                        </div>
                                    </div>
                                    <div class="pt-2 border-t border-slate-200/60 text-xs">
                                        <span class="text-slate-400">Servicios realizados:</span>
                                        <div class="mt-1 flex flex-wrap gap-1">
                                            @foreach ($atencionSeleccionada->atencionServicios as $as)
                                                <span class="rounded-md bg-white px-2 py-0.5 border border-slate-200 text-slate-700 text-[11px] font-medium">
                                                    {{ $as->servicio?->nombre }} (Bs {{ number_format((float)$as->precio_unitario, 2) }})
                                                </span>
                                            @endforeach
                                        </div>
                                    </div>
                                </div>
                            @endif
                        </div>
                    </div>

                    <!-- Tarjeta: Método de Pago y Referencia -->
                    <div class="rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs">
                        <div class="flex items-center gap-3 pb-4 border-b border-slate-100">
                            <div class="flex size-9 items-center justify-center rounded-xl bg-primary-50 text-primary-600">
                                <i data-lucide="credit-card" class="size-5"></i>
                            </div>
                            <div>
                                <h3 class="text-base font-bold text-slate-900">Método de Pago <x-cu-marker code="CU17" /></h3>
                                <p class="text-xs text-slate-500">Selecciona cómo realiza el abono el cliente</p>
                            </div>
                        </div>

                        <div class="mt-5 space-y-4">
                            <!-- Opciones de métodos con botones visuales -->
                            <div>
                                <label class="block text-xs font-semibold text-slate-700 mb-2">Forma de pago elegida <span class="text-rose-500">*</span></label>
                                <div class="grid grid-cols-2 sm:grid-cols-4 gap-2.5">
                                    @foreach ($metodosPago as $metodo)
                                        <label
                                            class="flex flex-col items-center justify-center rounded-xl border p-3 cursor-pointer transition-all text-center"
                                            :class="idMetodoPago == '{{ $metodo->id_metodo_pago }}' ? 'border-primary-600 bg-primary-50/40 text-primary-700 ring-2 ring-primary-500/20' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'"
                                        >
                                            <input
                                                type="radio"
                                                name="id_metodo_pago"
                                                value="{{ $metodo->id_metodo_pago }}"
                                                x-model="idMetodoPago"
                                                class="sr-only"
                                            />
                                            <i data-lucide="{{ str_contains($metodo->nombre, 'EFECTIVO') ? 'banknote' : (str_contains($metodo->nombre, 'QR') ? 'qr-code' : 'credit-card') }}" class="size-5 mb-1"></i>
                                            <span class="text-xs font-semibold">{{ $metodo->nombre }}</span>
                                        </label>
                                    @endforeach
                                    <label class="flex flex-col items-center justify-center rounded-xl border p-3 cursor-pointer transition-all text-center" :class="esPaypal ? 'border-primary-600 bg-primary-50/40 text-primary-700 ring-2 ring-primary-500/20' : 'border-slate-200 bg-white text-slate-600 hover:bg-slate-50'">
                                        <input type="radio" name="id_metodo_pago" value="paypal" x-model="idMetodoPago" class="sr-only">
                                        <span class="text-sm font-extrabold text-[#0070ba] mb-1">PayPal</span>
                                        <span class="text-xs font-semibold">PayPal</span>
                                    </label>
                                </div>
                                <div x-cloak x-show="esPaypal" class="mt-4 rounded-xl border border-slate-200 bg-slate-50 p-4 text-xs text-slate-600 space-y-2">
                                    <p>Genera un enlace para pagar, copiarlo o enviarlo al correo registrado del propietario.</p>
                                    <p x-show="!idAtencion" class="font-medium text-primary-700">Selecciona una atención pendiente para continuar.</p>
                                    <p x-show="!paypalConfigurado" class="font-medium text-rose-700">PayPal aún no está configurado. Consulta al administrador.</p>
                                    <p x-show="Number(descuento) > 0" class="font-medium text-rose-700">Para usar PayPal, retira el descuento o ajusta el importe.</p>
                                    <p class="text-slate-500">Sandbox · pago simulado, sin cargo real.</p>
                                </div>
                            </div>

                            <!-- Campo de Efectivo y Cambio (visible si es Efectivo) -->
                            <div x-show="!esPaypal && String(idMetodoPago) === idEfectivo" class="grid grid-cols-1 sm:grid-cols-2 gap-4 pt-2 border-t border-slate-100">
                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Efectivo entregado por cliente</label>
                                    <div class="relative">
                                        <span class="absolute left-3 top-1/2 -translate-y-1/2 text-xs font-bold text-slate-400">Bs</span>
                                        <input
                                            type="number"
                                            step="0.01"
                                            x-model="efectivoRecibido"
                                            placeholder="0.00"
                                            class="w-full rounded-xl border border-slate-200 bg-slate-50/50 pl-7 pr-3 py-2 text-xs font-mono text-slate-800 focus-ring"
                                        />
                                    </div>
                                </div>

                                <div>
                                    <label class="block text-xs font-semibold text-slate-700 mb-1">Cambio a devolver</label>
                                    <div class="rounded-xl border border-slate-200 bg-slate-50 px-3 py-2 text-xs font-mono font-bold text-emerald-700">
                                        Bs <span x-text="cambio.toFixed(2)"></span>
                                    </div>
                                </div>
                            </div>

                            <!-- Referencia / Voucher -->
                            <div x-show="!esPaypal">
                                <label for="referencia" class="block text-xs font-semibold text-slate-700 mb-1">
                                    N° de Referencia / Voucher / Autorización <span class="text-slate-400 font-normal">(opcional)</span>
                                </label>
                                <input
                                    type="text"
                                    id="referencia"
                                    name="referencia"
                                    placeholder="Referencia de la operación"
                                    class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3 py-2 text-xs text-slate-800 focus-ring"
                                />
                            </div>

                            <!-- Observaciones -->
                            <div>
                                <label for="observaciones" class="block text-xs font-semibold text-slate-700 mb-1">Observaciones o concepto</label>
                                <input
                                    type="text"
                                    id="observaciones"
                                    name="observaciones"
                                    placeholder="Notas del cobro..."
                                    class="w-full rounded-xl border border-slate-200 bg-slate-50/50 px-3 py-2 text-xs text-slate-800 focus-ring"
                                />
                            </div>
                        </div>
                    </div>

                </div>

                <!-- Columna Derecha: Tarjeta de Liquidación y Confirmación (1 col) -->
                <div class="space-y-6">
                    <div class="sticky top-20 rounded-2xl border border-slate-200/80 bg-white p-6 shadow-xs space-y-5">
                        <h3 class="text-base font-bold text-slate-900 border-b border-slate-100 pb-3">Resumen de Liquidación</h3>

                        <!-- Importe Base -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Importe antes del descuento (Bs.) <span class="text-rose-500">*</span></label>
                            <input
                                type="number"
                                step="0.01"
                                min="0.01"
                                x-model="montoBase"
                                required
                                class="w-full rounded-xl border border-slate-200 bg-white p-2.5 text-sm font-mono font-bold text-slate-900 focus-ring"
                            />
                            <fieldset x-show="!esPaypal" :disabled="esPaypal" class="space-y-2 rounded border p-3">
                                <legend class="px-1 text-xs font-semibold">Dividir el pago <x-cu-marker code="CU17" /></legend>
                                <label class="block text-sm">Segundo medio
                                    <select name="id_segundo_metodo" x-model="segundoMetodo" class="block w-full rounded border p-2">
                                        <option value="">Un solo medio</option>
                                        @foreach($metodosPago as $metodo)
                                            <option value="{{ $metodo->id_metodo_pago }}">{{ $metodo->nombre }}</option>
                                        @endforeach
                                    </select>
                                </label>
                                <label class="block text-sm" x-show="segundoMetodo">Importe del segundo medio (Bs)
                                    <input name="monto_segundo_metodo" type="number" step="0.01" min="0.01" x-model="montoSegundoMetodo" :disabled="!segundoMetodo || esPaypal" :required="!!segundoMetodo && !esPaypal" class="block w-full rounded border p-2">
                                </label>
                                <p x-show="segundoMetodo" class="text-xs" x-text="'Primer medio: Bs ' + Math.max(0, totalFinal - Number(montoSegundoMetodo)).toFixed(2)"></p>
                            </fieldset>
                            <input type="hidden" name="monto" :value="totalFinal.toFixed(2)">
                        </div>

                        <label class="block text-xs font-semibold">Concepto<input type="text" name="concepto" :required="!idAtencion && @js(!$cargoSeleccionado)" maxlength="255" value="{{ old('concepto') }}" placeholder="Concepto del cobro directo" class="mt-1 block w-full rounded border p-2"></label>
                        <label class="block text-xs font-semibold" x-show="Number(descuento)>0">Motivo del descuento<input name="motivo_descuento" :required="Number(descuento)>0" maxlength="255" value="{{ old('motivo_descuento') }}" class="mt-1 block w-full rounded border p-2"></label>
                        <!-- Descuento adicional -->
                        <div>
                            <label class="block text-xs font-semibold text-slate-700 mb-1">Descuento aplicado (Bs)</label>
                            <input
                                type="number"
                                step="0.01"
                                min="0"
                                name="descuento"
                                x-model="descuento"
                                placeholder="0.00"
                                class="w-full rounded-xl border border-slate-200 bg-slate-50/50 p-2 text-xs font-mono text-slate-800 focus-ring"
                            />
                        </div>

                        <!-- Desglose Final -->
                        <div class="rounded-xl bg-slate-50 p-4 border border-slate-100 space-y-2 text-xs">
                            <div class="flex justify-between text-slate-500">
                                <span>Subtotal:</span>
                                <span class="font-mono" x-text="'Bs ' + (parseFloat(montoBase) || 0).toFixed(2)"></span>
                            </div>
                            <div class="flex justify-between text-rose-600" x-show="descuento > 0">
                                <span>Descuento:</span>
                                <span class="font-mono" x-text="'-Bs ' + (parseFloat(descuento) || 0).toFixed(2)"></span>
                            </div>
                            <div class="pt-2 border-t border-slate-200 flex justify-between items-center text-sm font-bold text-slate-900">
                                <span>Total a Cobrar:</span>
                                <span class="font-mono text-xl text-primary-600" x-text="'Bs ' + totalFinal.toFixed(2)"></span>
                            </div>
                            <p x-cloak x-show="esPaypal && tasa > 0" class="text-right text-slate-500" x-text="'PayPal: aprox. USD ' + (totalFinal / tasa).toFixed(2)"></p>
                        </div>

                        <!-- Botón de Confirmación -->
                        <button
                            type="submit"
                            :disabled="totalFinal <= 0 || (esPaypal && (!idAtencion || !paypalConfigurado || Number(descuento) > 0))"
                            :style="esPaypal ? 'background-color: #0070ba' : ''"
                            class="w-full inline-flex items-center justify-center gap-2 rounded-xl bg-primary-600 py-3 text-sm font-semibold text-white shadow-xs hover:bg-primary-700 disabled:opacity-50 transition-colors"
                        >
                            <i data-lucide="check-circle" class="size-4"></i>
                            <span x-text="esPaypal ? 'Continuar con PayPal' : 'Procesar y emitir recibo'"></span>
                            <x-cu-marker code="CU37" x-show="esPaypal" />
                        </button>

                        <p class="text-center text-[11px] text-slate-400" x-text="esPaypal ? 'El cobro se registrará después de confirmar el pago.' : 'Se generará el recibo y se actualizará la atención.'"></p>
                    </div>
                </div>
            </div>

        </form>
        @if(!$atencionSeleccionada && !$cargoSeleccionado)
            <a x-show="idAtencion" :href="@js(route('caja.cobro')) + '?id_atencion=' + encodeURIComponent(idAtencion)" class="inline-block rounded border bg-white px-4 py-2 text-sm font-semibold text-primary-700">Ver anticipos de la atención</a>
        @endif
        @foreach($anticipos as $anticipo)
            <form method="POST" action="{{ route('caja.anticipos.aplicar', $anticipo) }}" class="flex flex-wrap items-end gap-3 rounded-xl border bg-white p-4">
                @csrf
                <input type="hidden" name="clave_aplicacion" value="{{ old('clave_aplicacion', (string) \Illuminate\Support\Str::uuid()) }}">
                @if($cargoSeleccionado)
                    <input type="hidden" name="id_cargo" value="{{ $cargoSeleccionado->getKey() }}">
                @elseif($atencionSeleccionada)
                    <input type="hidden" name="id_atencion" value="{{ $atencionSeleccionada->getKey() }}">
                @endif
                <label class="text-sm">Anticipo #{{ $anticipo->id_pago }} · Disponible Bs {{ number_format($anticipo->anticipoDisponibleCentavos() / 100, 2) }}
                    <input type="number" name="monto" min="0.01" max="{{ $anticipo->anticipoDisponibleCentavos() / 100 }}" step="0.01" required class="block rounded border p-2">
                </label>
                <button class="rounded bg-primary-600 px-4 py-2 text-white">Aplicar anticipo <x-cu-marker code="CU17" /></button>
            </form>
        @endforeach
        @if($atencionSeleccionada?->motivo_gratuidad)
            <p class="rounded border bg-white p-4">Gratis · {{ $atencionSeleccionada->motivo_gratuidad }}</p>
        @elseif($atencionSeleccionada && in_array($atencionSeleccionada->estado, ['FINALIZADA', 'COMPLETADA'], true) && auth()->user()->hasRole(['SUPER_ADMIN', 'ADMIN']))
            <form method="POST" action="{{ route('caja.gratuidad', $atencionSeleccionada) }}" class="flex flex-wrap items-end gap-3 rounded-xl border bg-white p-4">
                @csrf
                <label>Motivo de gratuidad <input name="motivo" maxlength="255" required class="block rounded border p-2"></label>
                <button class="rounded border px-4 py-2 font-semibold">Autorizar atención gratuita <x-cu-marker code="CU16" /></button>
            </form>
        @endif


    </div>
@endsection
