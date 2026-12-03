@extends('layouts.app')
@section('title','Medicamentos e insumos — La Petdiatría')
@section('content')
<div class="catalogo-revision space-y-5">
@include('catalogos.mensajes')
<div class="flex flex-wrap items-center justify-between gap-3"><div><h1>Medicamentos e insumos <x-cu-marker code="CU12" /></h1><small>Existencias, lotes y consumo interno de la clínica</small></div><div class="flex flex-wrap gap-2"><a class="accion secundaria" href="{{ route('inventario.movimientos') }}">Movimientos</a><a class="accion secundaria" href="{{ route('inventario.lotes.index') }}">Lotes y vencimientos</a>@if($canEdit)<a class="accion" href="{{ route('inventario.productos.create') }}">Nuevo producto</a>@endif</div></div>
@if($canEdit)<div class="flex gap-3 text-sm"><a href="{{ route('inventario.index') }}">Catálogo médico</a><a href="{{ route('inventario.index',['revision'=>1]) }}">Pendientes de clasificación</a></div>@endif
<form class="panel grid gap-3 sm:grid-cols-3 lg:grid-cols-6" method="GET">
@if(request('revision'))<input type="hidden" name="revision" value="1">@endif
<div class="sm:col-span-2"><label>Nombre, marca o principio activo</label><input name="buscar" value="{{ request('buscar') }}"></div>
<div><label>Tipo</label><select name="tipo"><option value="">Todos</option>@foreach(['MEDICAMENTO','INSUMO','HERRAMIENTA','ACCESORIO','PETSHOP'] as $t)<option @selected(request('tipo')===$t)>{{ $t }}</option>@endforeach</select></div>
<div><label>Estado</label><select name="estado"><option value="">Todos</option>@foreach(['ACTIVO','INACTIVO'] as $e)<option @selected(request('estado')===$e)>{{ $e }}</option>@endforeach</select></div>
<div><label>Vencimiento</label><select name="vencimiento"><option value="">Todos</option><option value="VENCIDO" @selected(request('vencimiento')==='VENCIDO')>Vencidos</option><option value="POR_VENCER" @selected(request('vencimiento')==='POR_VENCER')>Próximos 30 días</option></select></div>
<div class="flex flex-wrap items-center gap-2"><label><input type="checkbox" name="stock_bajo" value="1" @checked(request('stock_bajo'))> Stock bajo</label><button class="accion">Filtrar</button></div>
</form>
<div class="panel overflow-x-auto"><table><thead><tr><th>Producto</th><th>Uso</th><th>Existencia registrada</th><th>Apta</th><th>Mínimo</th><th>Estado</th><th>Acciones</th></tr></thead><tbody>
@forelse($productos as $p)<tr><td><strong>{{ $p->nombre }}</strong><br><small>{{ $p->tipo }} · {{ $p->unidad_medida }}<br>{{ $p->medicamento?->principio_activo }}</small></td><td>{{ $p->uso_catalogo ?? 'Pendiente de clasificación' }}</td><td>{{ number_format($p->stock_calculado ?? 0,2) }}</td><td>{{ \App\Modulos\CajaPagos\Services\Moneda::decimal(\App\Modulos\InventarioProductos\Services\Existencias::disponible($p)) }}</td><td>{{ number_format($p->stock_minimo,2) }} @if(($p->stock_calculado ?? 0)<=$p->stock_minimo)<span class="text-amber-700">Stock bajo</span>@endif</td><td><x-state-badge :value="$p->estado" /></td><td><a href="{{ route('inventario.productos.show',$p->id_producto) }}">Ver ficha</a>@if($canEdit)<br><a href="{{ route('inventario.productos.edit',$p->id_producto) }}">Editar</a>@endif</td></tr>@empty<tr><td colspan="7">No hay productos con estos filtros.</td></tr>@endforelse
</tbody></table></div>{{ $productos->links() }}
</div>
@endsection
