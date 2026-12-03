<?php

namespace App\Modulos\InventarioProductos\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\CajaPagos\Models\MetodoPago;
use App\Modulos\CajaPagos\Models\Pago;
use App\Modulos\CajaPagos\Services\Moneda;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\InventarioProductos\Models\Venta;
use App\Modulos\InventarioProductos\Services\CatalogoProductos;
use App\Modulos\InventarioProductos\Services\Existencias;
use App\Modulos\InventarioProductos\Services\VentaInventario;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\View\View;

class PetShopWebController extends Controller
{
    /**
     * Catálogo del Pet Shop con cuadrícula/tabla, buscador, filtros, KPIs y carrito interactivo.
     */
    public function index(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('petshop')) {
            abort(403, 'No tienes permisos para acceder al módulo de Pet Shop.');
        }

        $query = Existencias::lectura(Producto::query())->whereIn('uso_catalogo', ['PETSHOP', 'AMBOS'])->withSum('movimientoInventarios as stock_calculado', 'cantidad')
            ->orderBy('nombre');

        // Búsqueda por nombre, marca o código de barras
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->whereLike('nombre', "%{$search}%")
                    ->orWhereLike('marca', "%{$search}%")
                    ->orWhereLike('descripcion', "%{$search}%")
                    ->orWhereLike('codigo_barra', "%{$search}%");
            });
        }

        // Filtro por Categoría
        if ($categoria = $request->input('categoria')) {
            $query->where('categoria', $categoria);
        }

        // Filtro por Estado
        if ($estado = $request->input('estado')) {
            $query->where('estado', $estado);
        } else {
            $query->where('estado', 'ACTIVO');
        }

        // Solo productos con stock
        if ($request->boolean('solo_con_stock')) {
            $query->whereRaw('COALESCE((SELECT SUM(cantidad) FROM movimiento_inventarios m WHERE m.id_producto=productos.id_producto),0)>0');
        }

        $productos = $query->paginate(24)->withQueryString();
        foreach ($productos as $p) {
            $p->stock_registrado = $p->stock_calculado;
            $p->stock_calculado = Moneda::decimal(Existencias::disponible($p));
        }

        // Categorías existentes para filtro
        $categorias = Producto::whereIn('uso_catalogo', ['PETSHOP', 'AMBOS'])->whereNotNull('categoria')
            ->distinct()
            ->pluck('categoria')
            ->sort()
            ->values();

        // Métodos de pago para venta rápida
        $metodosPago = MetodoPago::where('estado', 'ACTIVO')->whereRaw("UPPER(nombre) NOT LIKE '%PAYPAL%'")->get();

        // Clientes / Propietarios para asignar la venta
        $propietarios = Propietario::with('persona')
            ->limit(50)
            ->get();

        // KPIs del Pet Shop
        $totalProductos = Producto::whereIn('uso_catalogo', ['PETSHOP', 'AMBOS'])->where('estado', 'ACTIVO')->count();
        $ventasHoy = Venta::whereDate('fecha_hora', Carbon::today())->count();
        $ingresosVentasHoy = (float) Venta::whereDate('fecha_hora', Carbon::today())
            ->where('estado', '!=', 'ANULADA')
            ->sum('total');

        // Alertas de stock bajo
        $productosAlerta = Producto::whereIn('uso_catalogo', ['PETSHOP', 'AMBOS'])->withSum('movimientoInventarios as stock_calculado', 'cantidad')
            ->where('estado', 'ACTIVO')
            ->get()
            ->filter(fn ($p) => ($p->stock_calculado ?? 0) <= ($p->stock_minimo ?? 5))
            ->count();

        $productosAnteriores = Producto::whereIn('uso_catalogo', ['PETSHOP', 'AMBOS'])->whereIn('id_producto', collect(old('items', []))->pluck('id_producto'))->get()->keyBy('id_producto');
        $carritoAnterior = collect(old('items', []))->filter(fn ($i) => isset($productosAnteriores[$i['id_producto'] ?? 0]))->map(function ($i) use ($productosAnteriores) {
            $p = $productosAnteriores[$i['id_producto']];

            return ['id_producto' => $p->id_producto, 'nombre' => $p->nombre, 'precio_unitario' => (float) $p->precio_venta, 'cantidad' => $i['cantidad'], 'descuento' => $i['descuento'] ?? 0, 'stock_disponible' => (float) Moneda::decimal(Existencias::disponible($p))];
        })->values()->all();

        return view('petshop.index', compact(
            'productos',
            'carritoAnterior',
            'categorias',
            'metodosPago',
            'propietarios',
            'totalProductos',
            'ventasHoy',
            'ingresosVentasHoy',
            'productosAlerta'
        ));
    }

    /**
     * Formulario de creación de producto de Pet Shop.
     */
    public function create(): View
    {
        return app(InventarioWebController::class)->formulario(null, 'petshop');
    }

    /**
     * Almacena un nuevo producto en catálogo.
     */
    public function store(Request $request): RedirectResponse
    {
        $p = app(CatalogoProductos::class)->guardar($request->all(), 'petshop');

        return redirect()->route('petshop.productos.show', $p->id_producto)->with('success', 'Producto registrado.');
    }

    /**
     * Formulario de edición de producto.
     */
    public function edit(Producto $producto): View
    {
        return app(InventarioWebController::class)->formulario($producto, 'petshop');
    }

    /**
     * Actualiza los datos del producto.
     */
    public function update(Request $request, Producto $producto): RedirectResponse
    {
        $p = app(CatalogoProductos::class)->guardar($request->all(), 'petshop', $producto);

        return redirect()->route('petshop.productos.show', $p->id_producto)->with('success', 'Producto actualizado.');
    }

    /**
     * Procesa una venta rápida desde el carrito del Pet Shop y emite el cobro contable.
     */
    public function procesarVenta(Request $request): RedirectResponse
    {
        $v = app(VentaInventario::class)->confirmar($request->all());

        return redirect()->route('petshop.index')->with('success', "Venta #{$v->id_venta} registrada por Bs {$v->total}.");
    }

    /**
     * Historial de ventas de Pet Shop con tickets y detalle.
     */
    public function historialVentas(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('petshop')) {
            abort(403, 'No tienes permisos para acceder al módulo de Pet Shop.');
        }

        $query = Venta::with(['propietario.persona', 'usuario.persona', 'detalleVentas.producto', 'pagoVentas.pago.detallePagos.metodoPago'])
            ->orderByDesc('id_venta');

        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('id_venta', 'ilike', "%{$search}%")
                    ->orWhereHas('propietario.persona', function ($qp) use ($search) {
                        $qp->whereLike('nombre', "%{$search}%")
                            ->orWhereLike('apellido1', "%{$search}%");
                    });
            });
        }

        if ($fecha = $request->input('fecha')) {
            $query->whereDate('fecha_hora', $fecha);
        }

        $ventas = $query->paginate(15)->withQueryString();

        return view('petshop.ventas', compact('ventas'));
    }

    /**
     * Búsqueda rápida por código de barras para pistola lectora o entrada rápida.
     */
    public function buscarPorCodigo(Request $request): JsonResponse
    {
        $codigo = trim($request->input('codigo', ''));
        if (empty($codigo)) {
            return response()->json(['success' => false, 'message' => 'Código no proporcionado.'], 400);
        }

        $producto = Producto::whereIn('uso_catalogo', ['PETSHOP', 'AMBOS'])->withSum('movimientoInventarios as stock_calculado', 'cantidad')
            ->where(function ($q) use ($codigo) {
                $q->where('codigo_barra', $codigo);
                if (is_numeric($codigo)) {
                    $q->orWhere('id_producto', (int) $codigo);
                }
            })
            ->where('estado', 'ACTIVO')
            ->first();

        if (! $producto) {
            return response()->json([
                'success' => false,
                'message' => "Producto con código '{$codigo}' no encontrado.",
            ], 404);
        }

        return response()->json([
            'success' => true,
            'producto' => [
                'id_producto' => $producto->id_producto,
                'nombre' => $producto->nombre,
                'precio_venta' => (float) $producto->precio_venta,
                'stock' => (float) Moneda::decimal(Existencias::disponible($producto)),
                'codigo_barra' => $producto->codigo_barra,
            ],
        ]);
    }
}
