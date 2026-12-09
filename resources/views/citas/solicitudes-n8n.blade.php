<x-layout title="Solicitudes por chat">
    <div class="space-y-6">
        <a href="{{ route('citas.index') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-primary-700">
            <i data-lucide="arrow-left" class="size-4" aria-hidden="true"></i>
            Volver a la agenda
        </a>
        <div>
            <h1 class="text-2xl font-bold tracking-tight text-slate-900">Solicitudes por chat</h1>
            <p class="mt-1 text-sm text-slate-600">Revisa solicitudes y conversaciones entrantes de propietarios.</p>
        </div>
        <a href="{{ route('citas.visita') }}" class="inline-block text-sm font-semibold text-primary-700">Programar visita con varios servicios</a>
        @if (session('success'))
            <p role="status" class="rounded-lg border border-emerald-200 bg-emerald-50 px-4 py-3 text-sm text-emerald-800">{{ session('success') }}</p>
        @endif
        @foreach ($errors->all() as $error)
            <p role="alert" class="rounded-lg border border-rose-200 bg-rose-50 px-4 py-3 text-sm text-rose-800">{{ $error }}</p>
        @endforeach

        <section class="space-y-3 rounded-xl border border-slate-200 bg-slate-50/60 p-4 sm:p-5">
            <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900">
                <i data-lucide="calendar-clock" class="size-4 text-primary-700" aria-hidden="true"></i>
                Citas pendientes
            </h2>
            @forelse ($solicitudes as $solicitud)
                @php
                    $persona = $solicitud->mascota?->propietario?->persona;
                @endphp
                <div id="solicitud-{{ $solicitud->getKey() }}" class="scroll-mt-24 rounded-lg border border-slate-200 bg-white p-4 shadow-sm target:ring-2 target:ring-primary-500">
                    <p><strong>{{ $solicitud->mascota?->nombre }}</strong> · {{ $solicitud->servicio?->nombre }} · {{ $solicitud->inicio->format('d/m/Y g:i A') }}</p>
                    @if ($solicitud->inicio->lessThanOrEqualTo(now()))
                        <p class="font-semibold text-rose-700">Horario vencido. Coordina un nuevo horario con el propietario.</p>
                    @endif
                    <p>Profesional {{ $solicitud->profesional?->persona?->nombre }} {{ $solicitud->profesional?->persona?->apellido1 }}</p>
                    <p>{{ $persona?->nombre }} {{ $persona?->apellido1 }} · {{ $persona?->telefono ?: $persona?->email }}</p>
                    <div class="mt-2 flex flex-wrap gap-2">
                        <form method="POST" action="{{ route('citas.solicitudes-n8n.aprobar', $solicitud->getKey()) }}">
                            @csrf
                            <button class="min-h-9 rounded-lg bg-primary-700 px-3 py-1.5 text-sm font-semibold text-white hover:bg-primary-800" type="submit">Verificar y confirmar</button>
                        </form>
                        <form method="POST" action="{{ route('citas.solicitudes-n8n.rechazar', $solicitud->getKey()) }}">
                            @csrf
                            <button class="min-h-9 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 hover:bg-slate-50" type="submit">Rechazar solicitud</button>
                        </form>
                        <form method="POST" action="{{ route('citas.solicitudes-n8n.otro-horario', $solicitud->getKey()) }}">
                            @csrf
                            <button class="min-h-9 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 hover:bg-slate-50" type="submit">Pedir otro horario</button>
                        </form>
                    </div>
                </div>
            @empty
                <p class="rounded-lg border border-dashed border-slate-300 bg-white px-4 py-6 text-center text-sm text-slate-500">No hay citas pendientes.</p>
            @endforelse
            {{ $solicitudes->links() }}
        </section>

        <section class="space-y-3 rounded-xl border border-slate-200 bg-slate-50/60 p-4 sm:p-5">
            <h2 class="flex items-center gap-2 text-base font-semibold text-slate-900">
                <i data-lucide="messages-square" class="size-4 text-primary-700" aria-hidden="true"></i>
                Solicitudes de contacto
            </h2>
            @if (config('services.n8n.recepcion_chat_activo'))
                @if (request('estado_contactos') === 'CERRADA')
                    <a href="{{ route('citas.solicitudes-n8n') }}" class="text-sm font-semibold text-primary-700">Ver solicitudes abiertas</a>
                @else
                    <a href="{{ route('citas.solicitudes-n8n', ['estado_contactos' => 'CERRADA']) }}" class="text-sm font-semibold text-primary-700">Ver conversaciones cerradas</a>
                @endif
            @endif
            @forelse ($contactos as $contacto)
                @php
                    $persona = $contacto->propietario?->persona;
                @endphp
                <div id="contacto-{{ $contacto->getKey() }}" class="scroll-mt-24 rounded-lg border border-slate-200 bg-white p-4 shadow-sm target:ring-2 target:ring-primary-500">
                    <p><strong>{{ $persona?->nombre }} {{ $persona?->apellido1 }}</strong> · {{ $persona?->telefono ?: $persona?->email }}</p>
                    @if ($contacto->fecha_preferida)
                        <p>
                            @if ($contacto->mascota)
                                <a class="font-semibold text-primary-700" href="{{ route('mascotas.show', $contacto->mascota) }}">{{ $contacto->mascota->nombre }}</a>
                            @endif
                            · {{ $contacto->servicio?->nombre }} · Fecha preferida {{ $contacto->fecha_preferida }}
                        </p>
                    @endif
                    <p>{{ $contacto->motivo }}</p>
                    @if (\App\Modulos\Integraciones\Services\ConversacionRecepcionN8n::habilitado($contacto->id_propietario, $contacto->canal_id))
                        <p class="mt-1 text-sm text-slate-600">
                            {{ ['PENDIENTE' => 'Pendiente', 'EN_ATENCION' => 'En atención', 'CERRADA' => 'Cerrada'][$contacto->estado_chat] }}
                            @if ($contacto->recepcionista?->persona)
                                · {{ $contacto->recepcionista->persona->nombre }} {{ $contacto->recepcionista->persona->apellido1 }}
                            @endif
                            @if ($contacto->pendientes_lectura)
                                · <strong class="text-primary-700">{{ $contacto->pendientes_lectura }} sin leer</strong>
                            @endif
                        </p>
                        <a href="{{ route('citas.contactos-n8n.show', $contacto) }}" class="mt-3 inline-flex min-h-9 items-center rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-sm font-semibold text-slate-700 hover:bg-slate-50">
                            {{ $contacto->estado_chat === 'PENDIENTE' ? 'Atender solicitud' : 'Ver conversación' }}
                        </a>
                    @else
                        <form method="POST" action="{{ route('citas.contactos-n8n.marcar-atendido', $contacto) }}">
                            @csrf
                            <button class="mt-2 rounded border px-3 py-1 font-semibold" type="submit">Marcar atendido</button>
                        </form>
                    @endif
                </div>
            @empty
                <p class="rounded-lg border border-dashed border-slate-300 bg-white px-4 py-6 text-center text-sm text-slate-500">No hay solicitudes de contacto pendientes.</p>
            @endforelse
            {{ $contactos->links() }}
        </section>

        @if ($servicios->isNotEmpty())
            <section class="space-y-3">
                <h2 class="text-lg font-semibold">Modalidad de reserva por servicio</h2>
                @foreach ($servicios as $servicio)
                    <form method="POST" action="{{ route('citas.servicios-n8n.modalidad', $servicio->getKey()) }}" class="flex flex-wrap items-center gap-2 rounded-lg border border-slate-200 bg-white p-3 shadow-sm">
                        @csrf
                        @method('PUT')
                        <label for="modalidad-{{ $servicio->getKey() }}">{{ $servicio->nombre }}</label>
                        <select id="modalidad-{{ $servicio->getKey() }}" name="modalidad" class="rounded border">
                            @foreach (['APROBACION' => 'Con aprobación', 'AUTOMATICA' => 'Automática', 'PRESENCIAL' => 'Presencial'] as $valor => $etiqueta)
                                <option value="{{ $valor }}" @selected($servicio->modalidad_reserva_n8n === $valor)>{{ $etiqueta }}</option>
                            @endforeach
                        </select>
                        <button class="min-h-9 rounded-lg bg-primary-700 px-3 py-1.5 text-sm font-semibold text-white hover:bg-primary-800" type="submit">Guardar</button>
                    </form>
                @endforeach
            </section>
        @endif
    </div>
</x-layout>
