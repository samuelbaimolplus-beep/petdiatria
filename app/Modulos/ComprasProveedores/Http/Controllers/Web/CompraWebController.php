<?php

namespace App\Modulos\ComprasProveedores\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\ComprasProveedores\Models\Compra;
use App\Modulos\ComprasProveedores\Models\Proveedor;
use App\Modulos\ComprasProveedores\Services\CatalogoProveedores;
use App\Modulos\ComprasProveedores\Services\RegistrarCompra;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\InventarioProductos\Services\AccesoInventario;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class CompraWebController extends Controller
{
    /**
     * Historial de compras a proveedores con KPIs y filtros.
     */
    public function index(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('compras')) {
            abort(403, 'No tienes permisos para acceder al módulo de compras.');
        }

        $query = Compra::with(['proveedor', 'detalleCompras.producto'])->orderByDesc('id_compra');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('observaciones', "%{$search}%")
                    ->when(ctype_digit((string) $search), fn ($w) => $w->orWhere('id_compra', (int) $search))
                    ->orWhereHas('proveedor', function ($qp) use ($search) {
                        $qp->whereLike('nombre', "%{$search}%")
                            ->orWhereLike('nit', "%{$search}%")->orWhereLike('nit_normalizado', '%'.(CatalogoProveedores::nit($search) ?? $search).'%');
                    });
            });
        }

        if ($idProveedor = $request->input('id_proveedor')) {
            $query->where('id_proveedor', $idProveedor);
        }

        if ($fecha = $request->input('fecha')) {
            $query->whereDate('fecha_hora', $fecha);
        }

        $compras = $query->paginate(15)->withQueryString();
        $proveedores = Proveedor::where('estado', 'ACTIVO')->orderBy('nombre')->get();

        // KPIs
        $totalComprasMes = (float) Compra::whereMonth('fecha_hora', Carbon::now()->month)
            ->whereYear('fecha_hora', Carbon::now()->year)
            ->sum('total');
        $cantidadComprasMes = Compra::whereMonth('fecha_hora', Carbon::now()->month)->count();
        $proveedoresActivos = Proveedor::where('estado', 'ACTIVO')->count();
        $ultimaCompra = Compra::latest('id_compra')->first();

        return view('compras.index', compact(
            'compras',
            'proveedores',
            'totalComprasMes',
            'cantidadComprasMes',
            'proveedoresActivos',
            'ultimaCompra'
        ));
    }

    /**
     * Formulario interactivo para registrar una compra a proveedor.
     */
    public function create(): View
    {
        AccesoInventario::admin('compras');
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('compras')) {
            abort(403, 'No tienes permisos para acceder al módulo de compras.');
        }

        $proveedores = Proveedor::where('estado', 'ACTIVO')->orderBy('nombre')->get();
        $productos = Producto::withSum('movimientoInventarios as stock_actual', 'cantidad')
            ->where('estado', 'ACTIVO')->whereNotNull('uso_catalogo')
            ->orderBy('nombre')
            ->get();

        return view('compras.create', compact('proveedores', 'productos'));
    }

    /**
     * Registra la compra e impacta de inmediato el inventario mediante movimientos de ENTRADA.
     */
    public function store(Request $request): RedirectResponse
    {
        $c = app(RegistrarCompra::class)->confirmar($request->all());

        return redirect()->route('compras.show', $c->id_compra)->with('success', 'Compra confirmada una sola vez; inventario actualizado.');
    }

    /**
     * Muestra el detalle de una compra con su impacto en inventario.
     */
    public function show(Compra $compra): View|\Illuminate\Http\Response
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('compras')) {
            abort(403, 'No tienes permisos para acceder al módulo de compras.');
        }

        $compra->load(['proveedor', 'detalleCompras.producto', 'detalleCompras.movimientoInventarios.lote']);
        foreach ($compra->detalleCompras as $d) {
            $d->setRelation('lotes', $d->movimientoInventarios->pluck('lote')->filter()->unique('id_lote')->values());
        }

        if (request()->has('formato')) {
            $formato = request()->query('formato');
            abort_unless(is_string($formato) && isset(\App\Support\Descargas::DOCUMENTOS[$formato]), 404);

            return \App\Support\Descargas::detalle('compras.show', compact('compra'), 'compra-'.$compra->getKey(), $formato);
        }

        return view('compras.show', compact('compra'));
    }

    /**
     * Directorio de Proveedores.
     */
    public function proveedores(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('compras')) {
            abort(403, 'No tienes permisos para acceder a proveedores.');
        }

        $query = Proveedor::withCount('compras')->orderBy('nombre');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('nombre', "%{$search}%")
                    ->orWhereLike('nit', "%{$search}%")->orWhereLike('nit_normalizado', '%'.(CatalogoProveedores::nit($search) ?? $search).'%')
                    ->orWhereLike('telefono', "%{$search}%")
                    ->orWhereLike('email', "%{$search}%");
            });
        }

        if ($request->filled('estado')) {
            $query->where('estado', $request->input('estado'));
        }
        $proveedores = $query->paginate(15)->withQueryString();

        return view('compras.proveedores', compact('proveedores'));
    }

    /**
     * Guarda un nuevo proveedor.
     */
    public function storeProveedor(Request $request): RedirectResponse
    {
        app(CatalogoProveedores::class)->guardar($request->all());

        return redirect()->route('compras.proveedores')->with('success', 'Proveedor guardado.');
    }

    /**
     * Actualiza los datos de un proveedor.
     */
    public function updateProveedor(Request $request, Proveedor $proveedor): RedirectResponse
    {
        app(CatalogoProveedores::class)->guardar($request->all(), $proveedor);

        return redirect()->route('compras.proveedores')->with('success', 'Proveedor guardado.');
    }
}
