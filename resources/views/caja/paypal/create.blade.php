@extends('layouts.app')

@section('title', 'PayPal Sandbox — La Petdiatría')

@section('content')
    <div class="max-w-3xl mx-auto space-y-6">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <div>
                <p class="text-xs font-semibold text-primary-600">Caja y Cobros</p>
                <h1 class="mt-1 text-2xl font-bold text-slate-900">Pago con PayPal <x-cu-marker code="CU37" /></h1>
                <p class="mt-1 text-sm text-slate-500">Genera un enlace de PayPal para una atención.</p>
            </div>
            <a href="{{ route('caja.cobro', $atencion ? ['id_atencion' => $atencion->id_atencion] : []) }}" class="rounded-xl border border-slate-200 bg-white px-4 py-2 text-sm font-semibold text-slate-700">Volver a cobros</a>
        </div>

        <p class="text-xs text-slate-500">Sandbox · Pago simulado, sin cargo real.</p>

        @if (! $configurado)
            <div class="rounded-xl border border-slate-200 bg-white p-4 text-sm text-slate-700" role="status">
                Los pagos de prueba aún no están disponibles. Solicita su habilitación al administrador del sistema.
            </div>
        @endif

        @if ($errors->any())
            <div class="rounded-xl border border-rose-200 bg-rose-50 p-4 text-sm text-rose-800" role="alert">
                <ul class="list-disc pl-5 space-y-1">
                    @foreach ($errors->all() as $error)
                        <li>{{ $error }}</li>
                    @endforeach
                </ul>
            </div>
        @endif

        <form method="GET" action="{{ route('caja.paypal.create') }}" class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs">
            <label for="buscar_atencion" class="block text-sm font-semibold text-slate-700">Buscar atención por número</label>
            <div class="mt-2 flex gap-3">
                <input id="buscar_atencion" name="id_atencion" type="number" min="1" step="1" required value="{{ old('id_atencion', $atencion?->id_atencion) }}" class="min-w-0 flex-1 rounded-xl border border-slate-200 p-2.5 text-sm" placeholder="Número de atención">
                <button type="submit" class="rounded-xl border border-slate-200 px-4 py-2 text-sm font-semibold text-slate-700">Buscar</button>
            </div>
        </form>

        @if ($atencion)
            <form method="POST" action="{{ route('caja.paypal.store') }}" class="rounded-2xl border border-slate-200 bg-white p-6 shadow-xs space-y-5"
                x-data="{ monto: @js(old('monto', number_format((float) $atencion->saldo_pendiente, 2, '.', ''))), tasa: @js((float) $tipoCambio) }">
                @csrf
                <input type="hidden" name="id_atencion" value="{{ $atencion->id_atencion }}">

                <div class="border-b border-slate-100 pb-4">
                    <h2 class="font-bold text-slate-900">Atención #{{ $atencion->id_atencion }}</h2>
                    <p class="mt-1 text-sm text-slate-600">{{ $atencion->paciente?->nombre ?? 'Paciente' }}</p>
                    <p class="mt-2 text-sm text-slate-700">Saldo pendiente: <strong>Bs {{ number_format((float) $atencion->saldo_pendiente, 2) }}</strong></p>
                </div>

                <div>
                    <label for="monto_paypal" class="block text-sm font-semibold text-slate-700">Importe a aplicar a la atención (Bs)</label>
                    <input id="monto_paypal" name="monto" type="number" inputmode="decimal" min="0.01" max="{{ number_format((float) $atencion->saldo_pendiente, 2, '.', '') }}" step="0.01" x-model="monto" value="{{ old('monto', number_format((float) $atencion->saldo_pendiente, 2, '.', '')) }}" required class="mt-2 w-full rounded-xl border border-slate-200 p-3 text-sm">
                    <p class="mt-2 text-xs text-slate-500">Puedes abonar una parte del saldo. El importe se comprobará antes de crear el enlace.</p>
                </div>

                @if (is_numeric($tipoCambio) && (float) $tipoCambio > 0)
                    <div class="rounded-xl bg-slate-50 p-4 text-sm text-slate-700">
                        <p>Conversión de prueba: <strong>Bs {{ number_format((float) $tipoCambio, 6) }} por USD 1</strong>.</p>
                        <p class="mt-1">PayPal recibirá aproximadamente <strong>USD <span x-text="Number.isFinite(Number(monto)) && tasa > 0 ? (Number(monto) / tasa).toFixed(2) : '0.00'">{{ number_format((float) old('monto', $atencion->saldo_pendiente) / (float) $tipoCambio, 2) }}</span></strong>.</p>
                        <p class="mt-2 text-xs text-slate-500">El importe definitivo en USD aparecerá en el enlace generado. Esta tasa es para la demostración.</p>
                    </div>
                @endif

                <div>
                    <label for="observaciones_paypal" class="block text-sm font-semibold text-slate-700">Nota interna (opcional)</label>
                    <textarea id="observaciones_paypal" name="observaciones" maxlength="500" rows="3" class="mt-2 w-full rounded-xl border border-slate-200 p-3 text-sm">{{ old('observaciones') }}</textarea>
                    <p class="mt-1 text-xs text-slate-500">Esta nota queda en caja y no se envía a PayPal.</p>
                </div>

                <button type="submit" @disabled(! $configurado || (float) $atencion->saldo_pendiente <= 0) class="w-full rounded-xl bg-primary-600 px-5 py-3 text-sm font-bold text-white disabled:opacity-50 disabled:cursor-not-allowed">Generar enlace de PayPal</button>
                <p class="text-xs text-slate-500">Generar el enlace todavía no registra un ingreso. El pago se registra después de su confirmación.</p>
            </form>
        @else
            <p class="text-sm text-slate-500">Busca una atención con saldo pendiente para preparar su pago.</p>
        @endif

        @if (($intentos ?? collect())->isNotEmpty())
            <section class="rounded-2xl border border-slate-200 bg-white p-5 shadow-xs" aria-label="Pagos de prueba recientes">
                <h2 class="font-bold text-slate-900">{{ $atencion ? 'Operaciones de la atención #'.$atencion->id_atencion : 'Operaciones recientes' }}</h2>
                <p class="mt-1 text-xs text-slate-500">Abre una operación para recuperar su enlace o consultar el resultado.</p>
                <div class="mt-4 overflow-x-auto">
                    <table class="w-full text-left text-sm">
                        <thead class="border-b border-slate-100 text-xs text-slate-500">
                            <tr><th class="py-2 pr-3">Atención</th><th class="py-2 pr-3">Importe</th><th class="py-2 pr-3">Estado</th><th class="py-2"><span class="sr-only">Seguimiento</span></th></tr>
                        </thead>
                        <tbody class="divide-y divide-slate-100">
                            @foreach ($intentos as $reciente)
                                <tr>
                                    <td class="py-3 pr-3">#{{ $reciente->id_atencion }}</td>
                                    <td class="py-3 pr-3 whitespace-nowrap">Bs {{ number_format((float) $reciente->monto_bob, 2) }}</td>
                                    <td class="py-3 pr-3">{{ ['CREADO' => 'Preparando', 'PENDIENTE' => 'Pendiente', 'COMPLETADO' => 'Confirmado', 'DENEGADO' => 'No aprobado', 'REVISION' => 'En revisión'][$reciente->estado] ?? 'En revisión' }}</td>
                                    <td class="py-3 text-right"><a href="{{ route('caja.paypal.show', $reciente) }}" class="font-semibold text-primary-600">Ver pago</a></td>
                                </tr>
                            @endforeach
                        </tbody>
                    </table>
                </div>
            </section>
        @endif
    </div>
@endsection
