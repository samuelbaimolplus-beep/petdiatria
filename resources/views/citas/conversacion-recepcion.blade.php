<x-layout title="Conversación con recepción">
    <div class="mx-auto max-w-5xl space-y-4">
        <a href="{{ route('citas.solicitudes-n8n', $contacto->estado_chat === 'CERRADA' ? ['estado_contactos' => 'CERRADA'] : []) }}" class="inline-flex items-center gap-2 text-sm font-semibold text-primary-700 hover:text-primary-800">
            <i data-lucide="arrow-left" class="size-4" aria-hidden="true"></i>
            Volver a solicitudes
        </a>
        @php($propietario = $contacto->propietario?->persona)
        <div class="flex flex-col gap-4 rounded-xl border border-slate-200 bg-white p-4 shadow-soft sm:flex-row sm:items-center sm:justify-between sm:p-5">
            <div class="flex min-w-0 items-center gap-3">
                <span class="flex size-11 shrink-0 items-center justify-center rounded-full bg-primary-50 text-sm font-bold text-primary-800" aria-hidden="true">
                    {{ mb_strtoupper(mb_substr($propietario?->nombre ?? 'P', 0, 1)) }}
                </span>
                <div class="min-w-0">
                    <h1 class="truncate text-lg font-bold text-slate-900">{{ $propietario?->nombre }} {{ $propietario?->apellido1 }}</h1>
                    <p class="mt-0.5 truncate text-sm text-slate-600">{{ $propietario?->telefono ?: $propietario?->email }}</p>
                </div>
            </div>
            <div class="flex flex-wrap items-center gap-3 sm:justify-end">
                <x-state-badge :value="$contacto->estado_chat" />
                @if (auth()->user()->canAccessModule('clientes'))
                    <a href="{{ route('clientes.show', $contacto->id_propietario) }}" class="inline-flex min-h-10 items-center gap-2 rounded-lg border border-slate-300 px-3 py-2 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                        <i data-lucide="user-round" class="size-4" aria-hidden="true"></i>
                        Ficha del propietario
                    </a>
                @endif
            </div>
        </div>

        @foreach ($errors->all() as $error)
            <p role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $error }}</p>
        @endforeach

        <section class="space-y-4 rounded-xl border border-slate-200 bg-white p-4 shadow-soft sm:p-5" aria-label="Historial de la conversación">
            <div id="historial-recepcion" class="max-h-[min(62vh,42rem)] overflow-y-auto rounded-lg bg-slate-50 p-3 sm:p-4" data-actualizacion="{{ route('citas.contactos-n8n.mensajes', $contacto) }}">
                @include('citas.partials.mensajes-recepcion')
            </div>

            @if ($contacto->estado_chat === 'PENDIENTE')
                <form method="POST" action="{{ route('citas.contactos-n8n.atender', $contacto) }}">
                    @csrf
                    <button class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-primary-700 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-800" type="submit">
                        <i data-lucide="messages-square" class="size-4" aria-hidden="true"></i>
                        Iniciar atención
                    </button>
                </form>
            @elseif ($asignada && $contacto->estado_chat === 'EN_ATENCION')
                <form method="POST" action="{{ route('citas.contactos-n8n.enviar', $contacto) }}" class="space-y-2">
                    @csrf
                    <input type="hidden" name="clave" value="{{ old('clave', $claveMensaje) }}">
                    <label for="mensaje-recepcion" class="block text-sm font-semibold text-slate-700">Mensaje a enviar por Telegram</label>
                    <textarea id="mensaje-recepcion" name="texto" rows="3" maxlength="3000" required class="block w-full resize-y border border-slate-300 bg-white p-3 text-sm text-slate-900 placeholder:text-slate-400 focus:border-primary-600 focus:ring-2 focus:ring-primary-600/20">{{ old('texto') }}</textarea>
                    <div class="flex flex-wrap items-center justify-between gap-3">
                        <p class="text-xs text-slate-500">El mensaje se enviará al propietario por Telegram.</p>
                        <button class="inline-flex min-h-10 items-center gap-2 rounded-lg bg-primary-700 px-4 py-2 text-sm font-semibold text-white hover:bg-primary-800" type="submit">
                            Enviar mensaje
                            <i data-lucide="send" class="size-4" aria-hidden="true"></i>
                        </button>
                    </div>
                </form>
                <form method="POST" action="{{ route('citas.contactos-n8n.cerrar', $contacto) }}">
                    @csrf
                    <button class="inline-flex min-h-9 items-center gap-2 rounded-lg px-3 py-2 text-sm font-semibold text-rose-700 hover:bg-rose-50" type="submit">
                        <i data-lucide="circle-check" class="size-4" aria-hidden="true"></i>
                        Cerrar conversación
                    </button>
                </form>
            @endif
        </section>
    </div>

    @if ($mensajes->onFirstPage() && $contacto->estado_chat !== 'CERRADA')
        <script>
            (() => {
                const historial = document.getElementById('historial-recepcion');
                const actualizar = async () => {
                    if (!document.hidden && !historial.contains(document.activeElement)) {
                        try {
                            const respuesta = await fetch(historial.dataset.actualizacion, { cache: 'no-store' });
                            if (respuesta.ok && !respuesta.redirected) {
                                const html = await respuesta.text();
                                if (!historial.contains(document.activeElement) && historial.innerHTML.trim() !== html.trim()) {
                                    historial.innerHTML = html;
                                }
                            }
                        } catch {
                            // La actualización del historial se vuelve a intentar en la próxima consulta.
                        }
                    }
                    window.setTimeout(actualizar, 5000);
                };
                window.setTimeout(actualizar, 5000);
            })();
        </script>
    @endif
</x-layout>
