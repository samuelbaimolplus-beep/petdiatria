<!DOCTYPE html>
<html lang="es">
<head>
    <meta charset="utf-8">
    <meta name="viewport" content="width=device-width, initial-scale=1">
    <meta name="robots" content="noindex, nofollow">
    <meta name="referrer" content="no-referrer">
    <title>Pago con PayPal · La Petdiatría</title>
    <style>
        * { box-sizing: border-box; }
        body { margin: 0; padding: 32px 16px; background: #f8fafc; color: #172033; font: 16px/1.6 system-ui, sans-serif; }
        main { max-width: 640px; margin: 0 auto; }
        .card { background: white; border: 1px solid #e2e8f0; border-radius: 20px; padding: 28px; }
        .brand { margin: 0 0 4px; color: #6251a7; font-weight: 700; }
        h1 { font-size: 26px; line-height: 1.25; margin: 0 0 20px; }
        .cu-label { display: inline-block; margin-left: 4px; border-radius: 4px; padding: 2px 5px; background: #eef2ff; color: #3730a3; font-size: 11px; }
        .notice { color: #64748b; font-size: 12px; margin: -12px 0 20px; }
        .message { padding: 14px 16px; border: 1px solid #cbd5e1; border-radius: 12px; margin-bottom: 20px; }
        .status { display: inline-block; background: #eef2ff; color: #4338ca; border-radius: 999px; padding: 4px 12px; font-weight: 700; }
        .status.done { background: #ecfdf5; color: #047857; }
        .status.review { background: #fff7ed; color: #9a3412; }
        dl { margin: 20px 0; }
        dl > div { display: flex; justify-content: space-between; gap: 16px; padding: 10px 0; border-bottom: 1px solid #f1f5f9; }
        dt { color: #64748b; }
        dd { margin: 0; font-weight: 600; text-align: right; overflow-wrap: anywhere; }
        .button { display: block; width: 100%; border: 0; border-radius: 12px; background: #6352ac; color: white; padding: 12px 18px; font: inherit; font-weight: 700; text-align: center; text-decoration: none; cursor: pointer; }
        .button.secondary { background: #f1f5f9; color: #334155; margin-top: 12px; }
        .button.paypal { background: #0070ba; color: white; }
        .link-row { display: flex; gap: 8px; }
        .link-row input { min-width: 0; }
        .copy { border: 1px solid #cbd5e1; border-radius: 10px; background: white; color: #4338ca; padding: 0 14px; font-weight: 700; cursor: pointer; }
        .muted { font-size: 13px; color: #64748b; }
        label { display: block; margin: 20px 0 6px; font-size: 14px; font-weight: 600; }
        input { width: 100%; border: 1px solid #cbd5e1; border-radius: 10px; padding: 10px; font: inherit; font-size: 13px; }
        .internal { border-top: 1px solid #e2e8f0; margin-top: 24px; padding-top: 20px; }
        .note { white-space: pre-wrap; overflow-wrap: anywhere; }
        a { color: #6352ac; }
        @media (max-width: 420px) { .card { padding: 20px; } dl > div { flex-direction: column; gap: 2px; } dd { text-align: left; } }
    </style>
</head>
<body>
@php
    $publico = $publico ?? false;
    $estados = [
        'CREADO' => 'Preparando pago',
        'PENDIENTE' => 'Pendiente de confirmación',
        'COMPLETADO' => 'Pago de prueba confirmado',
        'DENEGADO' => 'Pago no aprobado',
        'REVISION' => 'En revisión',
    ];
    $puedePagar = in_array($intento->estado, ['CREADO', 'PENDIENTE'], true) && filled($intento->approval_url);
@endphp
    <main>
        <div class="card">
            <p class="brand">La Petdiatría</p>
            <h1>Pago con PayPal @unless ($publico)<span class="cu-label">CU37</span>@endunless</h1>
            <div class="notice">Sandbox · Pago simulado, sin cargo real.</div>

            @if (filled($mensaje ?? null))
                <div class="message" role="status">{{ $mensaje }}</div>
            @endif

            <span class="status {{ $intento->estado === 'COMPLETADO' ? 'done' : ($intento->estado === 'REVISION' ? 'review' : '') }}" role="status">{{ $estados[$intento->estado] ?? 'Pendiente de revisión' }}</span>

            <dl>
                <div><dt>Importe de la atención</dt><dd>Bs {{ number_format((float) $intento->monto_bob, 2) }}</dd></div>
                <div><dt>Importe en PayPal Sandbox</dt><dd>USD {{ number_format((float) $intento->monto_usd, 2) }}</dd></div>
                <div><dt>Conversión de prueba</dt><dd>Bs {{ number_format((float) $intento->tipo_cambio, 6) }} / USD</dd></div>
            </dl>

            @if ($intento->estado === 'COMPLETADO')
                <p>El pago de prueba fue confirmado. Puedes cerrar esta página.</p>
            @elseif ($intento->estado === 'REVISION')
                <p>La operación necesita revisión en caja antes de finalizar. Consulta con recepción antes de iniciar otro pago.</p>
            @elseif ($intento->estado === 'DENEGADO')
                <p>PayPal no aprobó este pago. Consulta con recepción para preparar otro intento.</p>
            @elseif ($puedePagar)
                <a class="button paypal" href="{{ $intento->approval_url }}" rel="noreferrer noopener">Pagar con PayPal</a>
                <p class="muted">Usa el correo y la contraseña de tu cuenta Personal de Sandbox. El resultado se comprobará con PayPal.</p>
            @else
                <p>El pago todavía no está confirmado. Recepción puede consultar su estado.</p>
            @endif

            @if (! $publico)
                <section class="internal" aria-label="Seguimiento en caja">
                    @if ($errors->any())
                        <div class="message" role="alert">
                            @foreach ($errors->all() as $error)
                                <p>{{ $error }}</p>
                            @endforeach
                        </div>
                    @endif
                    @if ($puedePagar)
                        <div>
                            <label for="enlace_paypal">Enlace de pago</label>
                            <div class="link-row"><input id="enlace_paypal" type="url" readonly value="{{ $intento->approval_url }}"><button type="button" class="copy" id="copiar_enlace">Copiar</button></div>
                            <p class="muted" role="status" id="estado_copia"></p>
                        </div>
                        @php $correo = $intento->atencion?->paciente?->propietario?->persona?->email; @endphp
                        @if ($intento->estado === 'PENDIENTE')
                            <form method="POST" action="{{ route('caja.paypal.email', $intento) }}">
                                @csrf
                                <label>Correo del propietario</label>
                                <p class="muted">{{ $correo ?: 'No hay un correo registrado. Actualiza la ficha del propietario.' }}</p>
                                <button class="button secondary" type="submit" @disabled(! filter_var($correo, FILTER_VALIDATE_EMAIL))>Enviar enlace por correo</button>
                            </form>
                        @endif
                    @endif

                    @if ($intento->estado !== 'COMPLETADO')
                        <form method="POST" action="{{ route('caja.paypal.sync', $intento) }}">
                            @csrf
                            <button class="button secondary" type="submit">Consultar estado con PayPal <span class="cu-label">CU37</span></button>
                        </form>
                    @endif

                    <dl>
                        <div><dt>Atención</dt><dd>#{{ $intento->id_atencion }}</dd></div>
                        @if ($intento->id_pago)
                            <div><dt>Recibo de prueba</dt><dd>#{{ $intento->id_pago }}</dd></div>
                        @endif
                        @if ($intento->proveedor_order_id)
                            <div><dt>Orden PayPal</dt><dd>{{ $intento->proveedor_order_id }}</dd></div>
                        @endif
                        @if ($intento->proveedor_capture_id)
                            <div><dt>Operación PayPal</dt><dd>{{ $intento->proveedor_capture_id }}</dd></div>
                        @endif
                    </dl>
                    @if (filled($intento->observaciones))
                        <p class="muted">Nota interna</p>
                        <p class="note">{{ $intento->observaciones }}</p>
                    @endif
                    @if (filled($intento->detalle_revision))
                        <p class="muted">Revisión en caja</p>
                        <p class="note">{{ $intento->detalle_revision }}</p>
                    @endif
                    <a class="button secondary" href="{{ route('caja.index') }}">Volver a caja</a>
                    <a class="button secondary" href="{{ route('caja.paypal.create', ['id_atencion' => $intento->id_atencion]) }}">Ver operaciones de PayPal</a>
                </section>
            @endif
        </div>
    </main>
@if (! $publico && $puedePagar)
<script>
    document.getElementById('copiar_enlace').addEventListener('click', async function () {
        const campo = document.getElementById('enlace_paypal');
        const estado = document.getElementById('estado_copia');
        try {
            await navigator.clipboard.writeText(campo.value);
            estado.textContent = 'Enlace copiado.';
        } catch (error) {
            campo.select();
            estado.textContent = document.execCommand('copy') ? 'Enlace copiado.' : 'Selecciona y copia el enlace.';
        }
    });
</script>
@endif
</body>
</html>
