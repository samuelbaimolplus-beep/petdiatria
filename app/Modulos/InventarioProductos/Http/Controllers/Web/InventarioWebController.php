<?php

namespace App\Modulos\InventarioProductos\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\InventarioProductos\Models\MovimientoInventario;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\InventarioProductos\Services\AccesoInventario;
use App\Modulos\InventarioProductos\Services\CatalogoProductos;
use App\Modulos\InventarioProductos\Services\Existencias;
use App\Modulos\InventarioProductos\Services\MovimientosInventario;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class InventarioWebController extends Controller
{
    public function index(Request $request): View
    {
        $modulo = 'inventario';
        abort_unless(Auth::user()->canAccessModule($modulo), 403);
        $query = Existencias::lectura(Producto::with('medicamento'))->withSum('movimientoInventarios as stock_calculado', 'cantidad');
        if ($request->boolean('revision')) {
            AccesoInventario::admin($modulo);
            $query->whereNull('uso_catalogo');
        } else {
            $query->whereIn('uso_catalogo', ['MEDICO', 'AMBOS']);
        }
        if ($request->filled('buscar')) {
            $buscar = trim($request->input('buscar'));
            $query->where(fn ($q) => $q->whereLike('nombre', "%{$buscar}%")->orWhereLike('marca', "%{$buscar}%")->orWhereHas('medicamento', fn ($m) => $m->whereLike('principio_activo', "%{$buscar}%")));
        }
        foreach (['tipo', 'estado'] as $campo) {
            if ($request->filled($campo)) {
                $query->where($campo, $request->input($campo));
            }
        }
        if ($request->boolean('stock_bajo')) {
            $query->whereRaw('COALESCE((SELECT SUM(cantidad) FROM movimiento_inventarios m WHERE m.id_producto=productos.id_producto),0)<=COALESCE(stock_minimo,0)');
        }
        if ($request->filled('vencimiento')) {
            $query->whereHas('lotes', function ($q) use ($request) {
                $q->where('estado', 'ACTIVO');
                if ($request->input('vencimiento') === 'VENCIDO') {
                    $q->whereDate('fecha_vencimiento', '<', today());
                } else {
                    $q->whereBetween('fecha_vencimiento', [today()->toDateString(), today()->addDays(30)->toDateString()]);
                }
            });
        }
        $productos = $query->orderBy('nombre')->paginate(15)->withQueryString();
        $canEdit = AccesoInventario::esAdmin() && Auth::user()->canAccessModule($modulo, 'write');

        return view('catalogos.productos', compact('productos', 'modulo', 'canEdit'));
    }

    public function create(): View
    {
        return $this->formulario(null, 'inventario');
    }

    public function edit(int $id): View
    {
        return $this->formulario(Producto::findOrFail($id), 'inventario');
    }

    public function formulario(?Producto $producto, string $modulo): View
    {
        AccesoInventario::admin($modulo);
        if ($producto && $producto->uso_catalogo) {
            AccesoInventario::modulo($producto, $modulo);
        }

        return view('catalogos.producto-form', compact('producto', 'modulo'));
    }

    public function show(Request $request, int $id): View
    {
        $producto = Producto::with(['medicamento', 'lotes'])->findOrFail($id);
        $modulo = $request->routeIs('petshop.*') ? 'petshop' : 'inventario';
        if (! $producto->uso_catalogo) {
            AccesoInventario::admin($modulo);
        } else {
            AccesoInventario::modulo($producto, $modulo);
        }
        $movimientos = $producto->movimientoInventarios()->with('lote', 'usuario.persona')->orderByDesc('id_movimiento')->paginate(15)->withQueryString();
        $canEdit = AccesoInventario::esAdmin() && Auth::user()->canAccessModule($modulo, 'write');

        return view('catalogos.producto-ficha', compact('producto', 'movimientos', 'modulo', 'canEdit'));
    }

    public function storeProducto(Request $request): RedirectResponse
    {
        $p = app(CatalogoProductos::class)->guardar($request->all(), 'inventario');

        return redirect()->route('inventario.productos.show', $p->id_producto)->with('success', 'Producto registrado; existencia inicial conservada como movimiento.');
    }

    public function updateProducto(Request $request, int $id): RedirectResponse
    {
        $p = app(CatalogoProductos::class)->guardar($request->all(), 'inventario', Producto::findOrFail($id));

        return redirect()->route('inventario.productos.show', $p->id_producto)->with('success', 'Producto actualizado.');
    }

    public function movimientos(Request $request): View
    {
        $modulo = $request->routeIs('petshop.*') ? 'petshop' : 'inventario';
        abort_unless(Auth::user()->canAccessModule($modulo), 403);
        $usos = $modulo === 'petshop' ? ['PETSHOP', 'AMBOS'] : ['MEDICO', 'AMBOS'];
        $query = MovimientoInventario::with('producto', 'lote', 'usuario.persona')->whereHas('producto', fn ($q) => $q->whereIn('uso_catalogo', $usos));
        foreach (['id_producto', 'tipo_movimiento', 'motivo', 'id_usuario'] as $campo) {
            if ($request->filled($campo)) {
                $query->where($campo, $request->input($campo));
            }
        }
        if ($request->filled('desde')) {
            $query->whereDate('fecha_hora', '>=', $request->input('desde'));
        }
        if ($request->filled('hasta')) {
            $query->whereDate('fecha_hora', '<=', $request->input('hasta'));
        }
        $movimientos = $query->orderByDesc('id_movimiento')->paginate(20)->withQueryString();
        $productos = Producto::whereIn('uso_catalogo', $usos)->orderBy('nombre')->get();
        $canEdit = AccesoInventario::esAdmin() && Auth::user()->canAccessModule($modulo, 'write');
        $responsables = Usuario::with('persona')->whereHas('movimientoInventarios')->get();

        return view('catalogos.movimientos', compact('movimientos', 'productos', 'canEdit', 'modulo', 'responsables'));
    }

    public function storeMovimiento(Request $request): RedirectResponse
    {
        $modulo = $request->routeIs('petshop.*') ? 'petshop' : 'inventario';
        app(MovimientosInventario::class)->manual($request->all(), $modulo);

        return back()->with('success', 'Movimiento registrado.');
    }

    public function regularizar(Request $request): RedirectResponse
    {
        app(MovimientosInventario::class)->regularizar($request->all());

        return back()->with('success', 'Existencia asignada al lote sin cambiar el saldo global.');
    }

    public function alertas(Request $request): View
    {
        $request->merge(['vencimiento' => $request->input('vencimiento', 'VENCIDO')]);

        return $this->index($request);
    }
}
