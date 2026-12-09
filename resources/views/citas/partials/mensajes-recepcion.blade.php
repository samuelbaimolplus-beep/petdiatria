@php
    $estado = ['PENDIENTE' => 'Pendiente', 'EN_ATENCION' => 'En atención', 'CERRADA' => 'Cerrada'][$contacto->estado_chat];
    $nuevos = $mensajes->getCollection()->filter(fn ($mensaje) => $mensaje->remitente === 'PROPIETARIO' && ! $mensaje->leido_en);
    $responsable = $contacto->recepcionista?->persona;
    $envios = ['PENDIENTE' => 'En cola', 'RECLAMADO' => 'Enviando', 'ENVIADO' => 'Enviado', 'FALLO' => 'No enviado', 'INCIERTO' => 'Envío por verificar'];
@endphp
<header class="mb-3 flex flex-wrap items-center justify-between gap-2 border-b border-slate-200 pb-3">
    <div>
        <h2 class="text-sm font-bold text-slate-900">Historial de mensajes</h2>
        <p class="text-xs text-slate-600">{{ $estado }} @if ($responsable) · Atendido por {{ $responsable->nombre }} {{ $responsable->apellido1 }} @endif</p>
    </div>
    @if ($asignada && $nuevos->isNotEmpty())
        <form method="POST" action="{{ route('citas.contactos-n8n.leer', $contacto) }}">
            @csrf
            @foreach ($nuevos as $nuevo)
                <input type="hidden" name="mensajes[]" value="{{ $nuevo->getKey() }}">
            @endforeach
            <button type="submit" class="min-h-9 rounded-lg border border-slate-300 bg-white px-3 py-1.5 text-xs font-semibold text-slate-700 hover:bg-slate-50">Marcar mensajes visibles como leídos</button>
        </form>
    @endif
</header>

<div class="space-y-3">
    @if ($mensajes->currentPage() === $mensajes->lastPage())
        <div class="flex justify-start">
            <article class="max-w-[88%] rounded-xl border border-slate-200 bg-white p-3 shadow-sm sm:max-w-[80%]">
                <p class="text-xs font-semibold text-slate-700">Propietario <time class="ml-1 font-normal text-slate-500">{{ $contacto->created_at?->timezone('America/La_Paz')->format('d/m/Y g:i A') }}</time></p>
                <p class="mt-1 whitespace-pre-wrap break-words text-sm text-slate-800 [overflow-wrap:anywhere]">{{ $contacto->motivo }}</p>
            </article>
        </div>
    @endif
    @foreach ($mensajes->getCollection()->reverse() as $mensaje)
        @php($autor = $mensaje->recepcionista?->persona)
        @php($esPropietario = $mensaje->remitente === 'PROPIETARIO')
        @php($esSistema = $mensaje->remitente === 'SISTEMA')
        <div class="flex {{ $esPropietario ? 'justify-start' : ($esSistema ? 'justify-center' : 'justify-end') }}">
            <article class="max-w-[88%] rounded-xl border p-3 shadow-sm sm:max-w-[80%] {{ $esPropietario ? 'border-slate-200 bg-white' : ($esSistema ? 'border-slate-200 bg-slate-100' : 'border-primary-100 bg-primary-50') }} {{ $nuevos->contains($mensaje) ? 'ring-1 ring-primary-200' : '' }}">
                <div class="flex flex-wrap items-center gap-x-2 gap-y-1 text-xs">
                    <strong class="text-slate-800">{{ match ($mensaje->remitente) {
                        'PROPIETARIO' => 'Propietario',
                        'SISTEMA' => 'Sistema',
                        default => $autor ? trim($autor->nombre.' '.$autor->apellido1) : 'Recepción',
                    } }}</strong>
                    <time class="text-slate-500" datetime="{{ $mensaje->created_at->toIso8601String() }}">{{ $mensaje->created_at->timezone('America/La_Paz')->format('d/m/Y g:i A') }}</time>
                    @if ($nuevos->contains($mensaje))
                        <span class="rounded-full bg-primary-100 px-2 py-0.5 font-semibold text-primary-800">Sin leer</span>
                    @elseif ($mensaje->estado)
                        <span class="text-slate-500">{{ $envios[$mensaje->estado] ?? $mensaje->estado }}</span>
                    @endif
                </div>
                <p class="mt-1 whitespace-pre-wrap break-words text-sm text-slate-800 [overflow-wrap:anywhere]">{{ $mensaje->texto }}</p>
                @if ($asignada && $mensaje->estado === 'FALLO')
                    <form method="POST" action="{{ route('citas.contactos-n8n.reintentar', [$contacto, $mensaje->getKey()]) }}">
                        @csrf
                        <button type="submit" class="mt-2 text-xs font-semibold text-primary-700 hover:text-primary-800">Reintentar envío</button>
                    </form>
                @endif
            </article>
        </div>
    @endforeach
    @if ($mensajes->hasPages())
        {{ $mensajes->withPath(route('citas.contactos-n8n.show', $contacto))->links() }}
    @endif
</div>
