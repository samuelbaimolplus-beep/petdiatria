@if(auth()->user()->canAccessModule('citas', 'write'))
<div class="mt-5 space-y-3"><h3 class="font-semibold">Modificar períodos de ausencia</h3>
@foreach($bloqueosEditables as $bloqueo)
<details class="rounded-lg border bg-white p-3"><summary>Editar bloqueo #{{ $bloqueo->id_bloqueo }} — {{ $bloqueo->motivo }}</summary>
<form method="POST" action="{{ route('citas.bloqueos.update',$bloqueo->id_bloqueo) }}" class="mt-3 grid gap-3 md:grid-cols-2">@csrf @method('PUT')
<label>Desde<input required type="datetime-local" name="fecha_hora_inicio" value="{{ \Carbon\Carbon::parse($bloqueo->fecha_hora_inicio)->format('Y-m-d\TH:i') }}" class="block w-full rounded border p-2"></label>
<label>Hasta<input required type="datetime-local" name="fecha_hora_fin" value="{{ \Carbon\Carbon::parse($bloqueo->fecha_hora_fin)->format('Y-m-d\TH:i') }}" class="block w-full rounded border p-2"></label>
<label>Motivo<input required name="motivo" value="{{ $bloqueo->motivo }}" maxlength="255" class="block w-full rounded border p-2"></label>
<button class="rounded bg-indigo-600 p-2 text-white">Guardar período</button></form></details>
@endforeach
</div>
@endif
