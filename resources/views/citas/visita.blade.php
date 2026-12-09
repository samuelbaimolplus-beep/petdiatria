<x-layout title="Programar visita">
    <div class="pet-page-shell mx-auto max-w-5xl space-y-5">
        <a href="{{ route('citas.solicitudes-n8n') }}" class="inline-flex items-center gap-2 text-sm font-semibold text-primary-700 dark:text-primary-300">
            <i data-lucide="arrow-left" class="size-4"></i>
            Volver a solicitudes
        </a>
        <div>
            <p class="text-xs font-bold uppercase tracking-wider text-primary-600 dark:text-primary-300">Visita coordinada</p>
            <h1 class="mt-1 text-2xl font-bold text-slate-900 dark:text-slate-100">Programar varios servicios</h1>
        </div>
        @foreach ($errors->all() as $error)
            <p role="alert" class="text-rose-700">{{ $error }}</p>
        @endforeach
        @if (session('success'))
            <p role="status">{{ session('success') }}</p>
        @endif
        <x-card class="pet-panel">
            <div class="mb-4 border-b border-slate-100 pb-3 dark:border-slate-800">
                <h2 class="text-sm font-bold text-slate-900 dark:text-slate-100">Datos de la visita</h2>
                <p class="mt-0.5 text-xs text-slate-500 dark:text-slate-400">Selecciona primero paciente y servicios; luego consulta la disponibilidad.</p>
            </div>
            <form method="POST" action="{{ route('citas.visita.plan') }}" class="pet-form-grid">
                @csrf
                <label class="pet-form-half space-y-1 text-sm font-semibold">1. Mascota
                    <select name="mascota" required class="block w-full rounded-lg">
                        <option value="">Seleccionar</option>
                        @foreach ($mascotas as $mascota)
                            <option value="{{ $mascota->getKey() }}" @selected(old('mascota', $seleccion['mascota'] ?? null) == $mascota->getKey())>
                                {{ $mascota->nombre }} · {{ $mascota->propietario?->persona?->nombre }} {{ $mascota->propietario?->persona?->apellido1 }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <label class="pet-form-half space-y-1 text-sm font-semibold">4. Inicio deseado
                    <input required type="datetime-local" name="inicio" value="{{ old('inicio', $seleccion['inicio'] ?? '') }}" class="block w-full rounded-lg">
                </label>
                <label class="pet-form-half space-y-1 text-sm font-semibold">2. Primer servicio
                    <select name="primero" required class="block w-full rounded-lg">
                        <option value="">Seleccionar</option>
                        @foreach ($servicios as $servicio)
                            <option value="{{ $servicio->getKey() }}" @selected(old('primero', $seleccion['primero'] ?? null) == $servicio->getKey())>{{ $servicio->nombre }} · {{ $servicio->categoria }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="pet-form-half space-y-1 text-sm font-semibold">3. Servicios adicionales
                    <select name="otros[]" multiple size="5" class="block w-full rounded-lg">
                        @foreach ($servicios as $servicio)
                            <option value="{{ $servicio->getKey() }}" @selected(in_array($servicio->getKey(), (array) old('otros', $seleccion['otros'] ?? [])))>{{ $servicio->nombre }} · {{ $servicio->categoria }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="pet-form-field flex justify-end"><x-button type="submit" icon="calendar-search">Consultar horarios</x-button></div>
            </form>
        </x-card>

        @isset($plan)
            <x-card class="space-y-4">
                <div class="flex items-start justify-between gap-3 border-b border-slate-100 pb-3 dark:border-slate-800">
                    <div>
                        <p class="text-xs font-bold uppercase tracking-wider text-primary-600">Resumen coordinado</p>
                        <h2 class="mt-1 font-bold text-slate-900 dark:text-slate-100">Propuesta de visita</h2>
                    </div>
                    <span class="rounded-full bg-slate-100 px-2.5 py-1 text-xs font-semibold text-slate-600 dark:bg-slate-800 dark:text-slate-300">{{ count($plan['sesiones']) }} sesiones</span>
                </div>
                @foreach ($plan['faltantes'] as $faltante)
                    <p class="rounded-lg border border-rose-200 bg-rose-50 p-3 text-sm text-rose-700 dark:border-rose-900 dark:bg-rose-950/30 dark:text-rose-300">{{ $faltante }} no tiene disponibilidad para esa fecha.</p>
                @endforeach
                @foreach ($plan['sesiones'] as $sesion)
                    <div class="rounded-xl border border-slate-200 p-4 dark:border-slate-800">
                        <label class="flex items-start gap-2 font-semibold text-slate-900 dark:text-slate-100">
                            <input form="confirmar-visita" type="checkbox" name="incluidos[]" value="{{ $sesion['id_servicio'] }}" checked>
                            <span>{{ $sesion['servicio'] }} <span class="font-normal text-slate-500">· {{ $sesion['area'] }}</span></span>
                        </label>
                        <div class="mt-3 grid gap-2 text-sm sm:grid-cols-2">
                            <p class="text-slate-700 dark:text-slate-300"><span class="text-slate-400">Horario:</span> {{ \Carbon\Carbon::parse($sesion['inicio'])->format('d/m/Y g:i A') }} – {{ \Carbon\Carbon::parse($sesion['fin'])->format('g:i A') }}</p>
                            <p class="text-slate-700 dark:text-slate-300"><span class="text-slate-400">Profesional:</span> {{ $sesion['profesional'] }}</p>
                            <p class="text-slate-700 dark:text-slate-300"><span class="text-slate-400">Duración:</span> {{ $sesion['minutos'] }} min</p>
                            <p class="font-semibold text-slate-900 dark:text-slate-100"><span class="font-normal text-slate-400">Importe:</span> Bs {{ $sesion['precio'] }}</p>
                        </div>
                        @if ($sesion['espera']) <p class="mt-2 text-xs text-amber-700 dark:text-amber-300">Horario alternativo · {{ $sesion['espera'] }} min de espera</p> @endif
                        @if ($sesion['modalidad'] === 'APROBACION') <p class="mt-2 rounded-md bg-amber-50 px-2 py-1 text-xs font-semibold text-amber-800 dark:bg-amber-950/30 dark:text-amber-300">Requiere aprobación</p> @endif
                    </div>
                @endforeach
                @if ($plan['sesiones'])
                    @php($minutos = array_sum(array_column($plan['sesiones'], 'minutos')))
                    @php($espera = array_sum(array_column($plan['sesiones'], 'espera')))
                    <p>{{ $minutos }} min de servicios · {{ $espera }} min de espera desde el horario deseado · {{ $minutos + $espera }} min desde la hora solicitada. Totales de todos los servicios propuestos.</p>
                    <p>Precio estimado total Bs {{ number_format(array_sum(array_column($plan['sesiones'], 'precio')), 2) }}</p>
                    <form id="confirmar-visita" method="POST" action="{{ route('citas.visita.confirmar') }}">
                        @csrf
                        <input type="hidden" name="propuesta" value="{{ $propuesta }}">
                        @if ($plan['faltantes'])
                            <label class="mb-3 block"><input type="checkbox" name="aceptar_parcial" value="1" required> Reservar únicamente los servicios disponibles</label>
                        @endif
                        <x-button type="submit">Confirmar horarios propuestos</x-button>
                    </form>
                @endif
            </x-card>
        @endisset
    </div>
</x-layout>
