<x-layout title="Programar visita">
    <div class="mx-auto max-w-4xl space-y-5">
        <a href="{{ route('citas.solicitudes-n8n') }}" class="text-sm font-semibold text-primary-700">Volver a solicitudes</a>
        <h1 class="text-xl font-bold">Programar visita con varios servicios</h1>
        @foreach ($errors->all() as $error)
            <p role="alert" class="text-rose-700">{{ $error }}</p>
        @endforeach
        @if (session('success'))
            <p role="status">{{ session('success') }}</p>
        @endif
        <x-card>
            <form method="POST" action="{{ route('citas.visita.plan') }}" class="grid gap-4 sm:grid-cols-2">
                @csrf
                <label class="space-y-1 text-sm font-semibold">Mascota
                    <select name="mascota" required class="block w-full rounded-lg">
                        <option value="">Seleccionar</option>
                        @foreach ($mascotas as $mascota)
                            <option value="{{ $mascota->getKey() }}" @selected(old('mascota', $seleccion['mascota'] ?? null) == $mascota->getKey())>
                                {{ $mascota->nombre }} · {{ $mascota->propietario?->persona?->nombre }} {{ $mascota->propietario?->persona?->apellido1 }}
                            </option>
                        @endforeach
                    </select>
                </label>
                <label class="space-y-1 text-sm font-semibold">Inicio deseado
                    <input required type="datetime-local" name="inicio" value="{{ old('inicio', $seleccion['inicio'] ?? '') }}" class="block w-full rounded-lg">
                </label>
                <label class="space-y-1 text-sm font-semibold">Primer servicio
                    <select name="primero" required class="block w-full rounded-lg">
                        <option value="">Seleccionar</option>
                        @foreach ($servicios as $servicio)
                            <option value="{{ $servicio->getKey() }}" @selected(old('primero', $seleccion['primero'] ?? null) == $servicio->getKey())>{{ $servicio->nombre }} · {{ $servicio->categoria }}</option>
                        @endforeach
                    </select>
                </label>
                <label class="space-y-1 text-sm font-semibold">Añadir servicios
                    <select name="otros[]" multiple size="5" class="block w-full rounded-lg">
                        @foreach ($servicios as $servicio)
                            <option value="{{ $servicio->getKey() }}" @selected(in_array($servicio->getKey(), (array) old('otros', $seleccion['otros'] ?? [])))>{{ $servicio->nombre }} · {{ $servicio->categoria }}</option>
                        @endforeach
                    </select>
                </label>
                <div class="sm:col-span-2"><x-button type="submit">Consultar horarios</x-button></div>
            </form>
        </x-card>

        @isset($plan)
            <x-card class="space-y-4">
                <h2 class="font-bold">Propuesta de visita</h2>
                @foreach ($plan['faltantes'] as $faltante)
                    <p class="text-rose-700">{{ $faltante }} no tiene disponibilidad para esa fecha.</p>
                @endforeach
                @foreach ($plan['sesiones'] as $sesion)
                    <div class="border-b pb-3">
                        <label class="font-semibold">
                            <input form="confirmar-visita" type="checkbox" name="incluidos[]" value="{{ $sesion['id_servicio'] }}" checked>
                            {{ $sesion['servicio'] }} · {{ $sesion['area'] }}
                        </label>
                        <p>{{ \Carbon\Carbon::parse($sesion['inicio'])->format('d/m/Y g:i A') }} – {{ \Carbon\Carbon::parse($sesion['fin'])->format('g:i A') }}</p>
                        <p>{{ $sesion['profesional'] }} · {{ $sesion['minutos'] }} min · Bs {{ $sesion['precio'] }}</p>
                        @if ($sesion['espera']) <p>Horario alternativo · {{ $sesion['espera'] }} min de espera</p> @endif
                        @if ($sesion['modalidad'] === 'APROBACION') <p>Requiere aprobación</p> @endif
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
