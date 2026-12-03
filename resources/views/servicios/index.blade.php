@extends('layouts.app')
@section('title','Servicios — La Petdiatría')
@section('content')
<div class="catalogo-revision space-y-5">@include('catalogos.mensajes')
<div class="flex flex-wrap justify-between gap-3"><div><h1>Catálogo de servicios <x-cu-marker code="CU20" /></h1><small>Precio base, duración y disponibilidad para nuevas prestaciones</small></div>@if(\App\Modulos\InventarioProductos\Services\AccesoInventario::esAdmin() && auth()->user()->canAccessModule('servicios','write'))<a class="accion" href="{{ route('servicios.create') }}">Crear servicio <x-cu-marker code="CU20" /></a>@endif</div>
<form method="GET" class="panel flex flex-wrap gap-3"><input name="buscar" value="{{ request('buscar') }}" placeholder="Buscar servicio"><select name="estado"><option value="">Todos los estados</option>@foreach(['ACTIVO','INACTIVO'] as $e)<option @selected(request('estado')===$e)>{{ $e }}</option>@endforeach</select><button class="accion">Filtrar</button></form>
<div class="panel overflow-x-auto"><table><thead><tr><th>Servicio</th><th>Categoría</th><th>Precio base</th><th>Duración</th><th>Estado</th><th>Acción</th></tr></thead><tbody>@forelse($servicios as $s)<tr><td>{{ $s->nombre }}<br><small>{{ $s->descripcion }}</small></td><td>{{ $s->categoria }}</td><td>Bs {{ number_format($s->precio_base,2) }}</td><td>{{ $s->tiemposEstimados->isEmpty()?'Incompleta para agenda':$s->tiemposEstimados->count().' regla(s)' }}</td><td><x-state-badge :value="$s->estado" /></td><td><a href="{{ route('servicios.edit',$s->id_servicio) }}">Ver / configurar</a></td></tr>@empty<tr><td colspan="6">No hay servicios con estos filtros.</td></tr>@endforelse</tbody></table></div>{{ $servicios->links() }}
</div>
@endsection
