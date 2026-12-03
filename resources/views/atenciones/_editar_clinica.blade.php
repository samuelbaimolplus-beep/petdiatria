@if($canWriteClinical && $atencion->atencionVeterinaria)
<section class="mt-6 space-y-3 rounded-xl border bg-white p-5"><h2 class="font-bold">Actualizar diagnósticos y tratamientos</h2>
@foreach($atencion->atencionVeterinaria->diagnosticos as $diag)
<details class="rounded border p-3"><summary>Editar diagnóstico: {{ $diag->nombre }}</summary>
<form method="POST" action="{{ route('atenciones.diagnosticos.update',[$atencion->id_atencion,$diag->id_diagnostico]) }}" class="mt-3 space-y-3">@csrf @method('PUT')
<label class="block">Nombre<input required name="nombre" value="{{ $diag->nombre }}" maxlength="100" class="block w-full rounded border p-2"></label>
<label class="block">Tipo<select name="tipo"><option value="PRESUNTIVO" @selected($diag->tipo==='PRESUNTIVO')>Presuntivo</option><option value="DEFINITIVO" @selected($diag->tipo==='DEFINITIVO')>Definitivo</option></select></label>
<label class="block">Descripción<textarea name="descripcion" class="block w-full rounded border p-2">{{ $diag->descripcion }}</textarea></label>
<label class="block">Observaciones<textarea name="observaciones" class="block w-full rounded border p-2">{{ $diag->observaciones }}</textarea></label>
<button class="rounded bg-indigo-600 p-2 text-white">Actualizar diagnóstico</button></form></details>
@endforeach
@foreach($atencion->atencionVeterinaria->tratamientos as $trat)
<details class="rounded border p-3"><summary>Editar tratamiento: {{ $trat->medicamento ?: $trat->descripcion }}</summary>
<form method="POST" action="{{ route('atenciones.tratamientos.update',[$atencion->id_atencion,$trat->id_tratamiento]) }}" class="mt-3 grid gap-3 sm:grid-cols-2">@csrf @method('PUT')
@foreach(['descripcion'=>'Descripción','medicamento'=>'Medicamento o terapia','dosis'=>'Dosis','frecuencia'=>'Frecuencia','via_administracion'=>'Vía de administración','indicaciones'=>'Indicaciones'] as $campo=>$label)
<label>{{ $label }}<input name="{{ $campo }}" value="{{ $trat->$campo }}" class="block w-full rounded border p-2" @required($campo==='descripcion')></label>@endforeach
<label>Duración (días)<input name="duracion_dias" type="number" min="1" max="3650" value="{{ $trat->duracion_dias }}" class="block w-full rounded border p-2"></label>
<label>Inicio<input type="date" name="fecha_inicio" value="{{ substr((string)$trat->fecha_inicio,0,10) }}" required class="block w-full rounded border p-2"></label>
<label>Fin<input type="date" name="fecha_fin" value="{{ substr((string)$trat->fecha_fin,0,10) }}" class="block w-full rounded border p-2"></label>
<label>Estado<select name="estado">@foreach(['ACTIVO','SUSPENDIDO','COMPLETADO'] as $estado)<option @selected($trat->estado===$estado)>{{ $estado }}</option>@endforeach</select></label>
<button class="rounded bg-indigo-600 p-2 text-white">Actualizar tratamiento</button></form></details>
@endforeach</section>
@endif
