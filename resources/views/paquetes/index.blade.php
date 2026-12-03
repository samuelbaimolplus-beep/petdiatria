@extends('layouts.app')
@section('title','Paquetes de servicios — La Petdiatría')
@section('content')
<div class="catalogo-revision space-y-5">@include('catalogos.mensajes')
<div class="flex flex-wrap justify-between gap-3"><h1>Paquetes de servicios <x-cu-marker code="CU25" /></h1><div class="flex gap-2"><a class="accion secundaria" href="{{ route('paquetes.suscripciones') }}">Suscripciones existentes</a>@if(\App\Modulos\InventarioProductos\Services\AccesoInventario::esAdmin() && auth()->user()->canAccessModule('paquetes','write'))<a class="accion" href="{{ route('paquetes.create') }}">Crear paquete <x-cu-marker code="CU25" /></a>@endif</div></div>
<form method="GET" class="panel grid gap-3 sm:grid-cols-3"><input name="search" placeholder="Buscar paquete" value="{{ request('search') }}"><select name="estado"><option value="">Todos los estados</option>@foreach(['ACTIVO','INACTIVO'] as $e)<option @selected(request('estado')===$e)>{{ $e }}</option>@endforeach</select><button class="accion">Filtrar</button></form>
<div class="panel overflow-x-auto"><table><thead><tr><th>Paquete</th><th>Servicios</th><th>Asistencias</th><th>Costo</th><th>Estado</th><th>Acción</th></tr></thead><tbody>@forelse($paquetes as $p)<tr><td>{{ $p->nombre }}<br><small>{{ $p->descripcion }}</small></td><td>@foreach($p->detallePaquetes as $d){{ $d->servicio?->nombre }} × {{ $d->cantidad_incluida }}<br>@endforeach</td><td>{{ $p->detallePaquetes->sum('cantidad_incluida') }}</td><td>Bs {{ number_format($p->precio,2) }}</td><td><x-state-badge :value="$p->estado" /></td><td><a href="{{ route('paquetes.edit',$p->id_paquete) }}">Editar paquete</a></td></tr>@empty<tr><td colspan="6">Sin paquetes.</td></tr>@endforelse</tbody></table></div>{{ $paquetes->links() }}
</div>
@endsection
