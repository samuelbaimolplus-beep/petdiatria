@props(['paciente', 'seleccionado' => false])
@php
    $datos = app(\App\Modulos\ClientesMascotas\Services\SelectorPacientes::class)->datos($paciente);
@endphp
<option value="{{ $datos['id'] }}" @selected($seleccionado)
    data-titulo="{{ $datos['titulo'] }}" data-subtitulo="{{ $datos['subtitulo'] }}"
    data-propietario="{{ $datos['propietario'] }}" data-documento="{{ $datos['documento'] }}"
    data-especie="{{ $datos['especie'] }}">
    {{ $datos['titulo'] }}@if($datos['propietario']) · {{ $datos['propietario'] }}@endif
</option>
