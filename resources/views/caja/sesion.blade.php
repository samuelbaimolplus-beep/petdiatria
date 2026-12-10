<x-layout title="Apertura y arqueo de caja">
    <div class="mx-auto max-w-5xl space-y-5">
        <div class="flex flex-wrap items-center justify-between gap-3">
            <h1 class="text-2xl font-bold">Caja {{ $sesion ? 'abierta' : 'cerrada' }}</h1>
            <a class="rounded-lg border px-3 py-2" href="{{ route('caja.index') }}">Ver cobros y movimientos</a>
        </div>
        <x-errores-formulario />
        @if ($sesion)
            <div class="rounded-xl border p-4">
                Apertura #{{ $sesion->getKey() }} · {{ $sesion->responsable?->nombre_completo }} · {{ $sesion->apertura->format('d/m/Y H:i') }} · Inicial Bs {{ $sesion->monto_inicial }}
            </div>
            @if ($puedeAbrir || $conteo)
                <section id="revision-conteo" class="scroll-mt-24 space-y-3 rounded-xl border p-4">
                    <h2 class="font-bold">Conteo para revisión</h2>
                    @if ($conteo)
                        <p class="text-sm">Conteo informado: Bs {{ number_format($conteo->detalles['contado'] / 100, 2) }} · Diferencia registrada: Bs {{ number_format($conteo->detalles['diferencia'] / 100, 2) }}.</p>
                        @if ($conteo->detalles['huella'] !== $resumen['huella'])
                            <p class="text-sm">Los movimientos cambiaron desde el conteo. Vuelve a contar antes del cierre.</p>
                        @endif
                        @if ($conteo->detalles['observaciones'])<p class="text-sm">{{ $conteo->detalles['observaciones'] }}</p>@endif
                    @endif
                    @if ($puedeAbrir)
                        <form method="post" action="{{ route('caja.sesion.conteo', $sesion) }}" class="grid gap-3 sm:grid-cols-2">
                            @csrf
                            <x-field label="Efectivo contado (Bs)" required><x-input required name="efectivo_contado" type="number" min="0" step="0.01" /></x-field>
                            <x-field label="Observaciones"><x-input name="observaciones" maxlength="500" /></x-field>
                            <div><x-button variant="secondary" type="submit">Registrar conteo para revisión</x-button></div>
                        </form>
                    @endif
                </section>
            @endif
            @if ($resumen)
                <section class="space-y-3 rounded-xl border bg-white p-4 dark:bg-slate-900">
                    <h2 class="font-bold">Arqueo</h2>
                    <dl class="grid grid-cols-2 gap-3">
                        @foreach (['Ingresos' => $resumen['ingresos'], 'Salidas' => $resumen['salidas'], 'Efectivo esperado' => $resumen['esperado']] as $etiqueta => $monto)
                            <div><dt class="text-sm">{{ $etiqueta }}</dt><dd class="font-semibold">Bs {{ number_format($monto / 100, 2) }}</dd></div>
                        @endforeach
                    </dl>
                    <ul class="space-y-1">
                        @foreach ($resumen['metodos'] as $metodo)<li>{{ $metodo['metodo'] }} · Bs {{ number_format($metodo['centavos'] / 100, 2) }}</li>@endforeach
                    </ul>
                    <details>
                        <summary>Ver movimientos de esta sesión</summary>
                        @foreach ($resumen['pagos'] as $pago)<p>Recibo #{{ $pago->getKey() }} · Bs {{ $pago->monto_total }} · {{ $pago->estado }}</p>@endforeach
                        @foreach ($resumen['egresos'] as $egreso)<p>Egreso #{{ $egreso->getKey() }} · Bs {{ $egreso->monto }} · {{ $egreso->concepto }}</p>@endforeach
                        @foreach ($resumen['devoluciones'] as $devolucion)<p>Devolución #{{ $devolucion->getKey() }} · Bs {{ $devolucion->monto }}</p>@endforeach
                    </details>
                    <form method="post" action="{{ route('caja.sesion.cerrar', $sesion) }}" class="space-y-3"
                        x-data="{ contado: @js(old('efectivo_contado', '')), esperado: @js($resumen['esperado']), get diferencia() { return Math.round(Number(this.contado) * 100) - this.esperado } }">
                        @csrf
                        <input type="hidden" name="huella" value="{{ $resumen['huella'] }}">
                        <x-field label="Efectivo contado (Bs)" required><x-input required name="efectivo_contado" x-model="contado" type="number" min="0" step="0.01" /></x-field>
                        <p role="status" x-show="contado !== ''" x-text="diferencia === 0 ? 'Caja cuadrada' : (diferencia < 0 ? 'Faltante' : 'Sobrante') + ' de Bs ' + (Math.abs(diferencia) / 100).toFixed(2)"></p>
                        <x-field label="Justificación de la diferencia">
                            <textarea class="w-full rounded-lg border p-2 dark:bg-slate-900" maxlength="500" name="justificacion_diferencia" :required="contado !== '' && diferencia !== 0">{{ old('justificacion_diferencia') }}</textarea>
                        </x-field>
                        <x-field label="Observaciones"><textarea class="w-full rounded-lg border p-2 dark:bg-slate-900" maxlength="500" name="observaciones">{{ old('observaciones') }}</textarea></x-field>
                        <x-button type="submit">Autorizar y cerrar caja</x-button>
                    </form>
                </section>
            @endif
        @elseif ($puedeAbrir)
            @if (! \App\Modulos\CajaPagos\Models\SesionCaja::exists())
                <p class="rounded-lg border border-amber-400 p-3 text-sm">La primera apertura activa el control del efectivo. Revisa el corte de movimientos anteriores con administración.</p>
            @endif
            <form method="post" action="{{ route('caja.sesion.abrir') }}" class="space-y-3 rounded-xl border bg-white p-4 dark:bg-slate-900">
                @csrf
                <x-field label="Monto inicial en efectivo (Bs)" required><x-input required type="number" min="0" step="0.01" name="monto_inicial" value="{{ old('monto_inicial', '0.00') }}" /></x-field>
                <x-field label="Observaciones"><textarea class="w-full rounded-lg border p-2 dark:bg-slate-900" name="observaciones" maxlength="500">{{ old('observaciones') }}</textarea></x-field>
                <x-button type="submit">Abrir caja</x-button>
            </form>
        @endif
        @if ($historial)
            <section class="space-y-2 rounded-xl border p-4">
                <h2 class="font-bold">Historial de cierres</h2>
                <p class="text-sm">Movimientos sin sesión pendientes de consolidar: {{ $pendientes }}.
                    <a class="underline" href="{{ route('caja.cierre') }}">Revisar períodos históricos y pagos fuera de sesión</a>
                </p>
                @foreach ($historial as $cierre)
                    <p><a class="font-semibold underline" href="{{ route('caja.cierre.show', $cierre) }}">Cierre #{{ $cierre->getKey() }}</a> ·
                    {{ $cierre->fecha_hora_cierre }} ·
                    {{ $cierre->id_sesion_caja ? 'Sesión #'.$cierre->id_sesion_caja.' · Diferencia Bs '.$cierre->diferencia : 'Histórico sin apertura explícita' }}</p>
                @endforeach
                {{ $historial->links() }}
            </section>
        @endif
    </div>
</x-layout>
