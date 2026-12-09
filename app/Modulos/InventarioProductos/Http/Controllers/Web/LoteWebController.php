<?php

namespace App\Modulos\InventarioProductos\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\InventarioProductos\Models\Lote;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\InventarioProductos\Services\AccesoInventario;
use App\Modulos\InventarioProductos\Services\GestionLotes;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;

class LoteWebController extends Controller
{
    public function index(Request $request)
    {
        $modulo = $request->input('ambito', 'inventario');
        abort_unless(in_array($modulo, ['inventario', 'petshop']) && Auth::user()->canAccessModule($modulo), 403);
        $usos = $modulo === 'petshop' ? ['PETSHOP', 'AMBOS'] : ['MEDICO', 'AMBOS'];
        $q = Lote::with('producto')->withSum('movimientoInventarios as saldo', 'cantidad')->whereHas('producto', fn ($q) => $q->whereIn('uso_catalogo', $usos));
        if ($request->filled('id_producto')) {
            $q->where('id_producto', $request->input('id_producto'));
        }
        if ($request->filled('buscar')) {
            $q->whereLike('numero_lote', '%'.$request->input('buscar').'%');
        }
        if ($request->filled('estado')) {
            $q->where('estado', $request->input('estado'));
        }
        if ($request->input('vencimiento') === 'ALERTA') {
            $q->conAlertaVencimiento(today());
        }
        if ($request->input('vencimiento') === 'VENCIDO') {
            $q->whereDate('fecha_vencimiento', '<', today());
        }
        if ($request->input('vencimiento') === 'POR_VENCER') {
            $q->whereBetween('fecha_vencimiento', [today()->toDateString(), today()->addDays(30)->toDateString()]);
        }
        $lotes = $q->orderBy('fecha_vencimiento')->paginate(20)->withQueryString();
        $productos = Producto::whereIn('uso_catalogo', $usos)->orderBy('nombre')->get();
        $canEdit = AccesoInventario::esAdmin() && Auth::user()->canAccessModule($modulo, 'write');

        return view('catalogos.lotes', compact('lotes', 'productos', 'modulo', 'canEdit'));
    }

    public function show(Request $request, int $id)
    {
        $lote = Lote::with('producto')->findOrFail($id);
        $producto = $lote->producto;
        $modulo = $request->input('ambito', 'inventario');
        AccesoInventario::modulo($producto, $modulo);
        $movimientos = $lote->movimientoInventarios()->with('usuario.persona')->orderByDesc('id_movimiento')->paginate(20);
        $canEdit = AccesoInventario::esAdmin() && Auth::user()->canAccessModule($modulo, 'write');

        return view('catalogos.lote-ficha', compact('lote', 'producto', 'modulo', 'movimientos', 'canEdit'));
    }

    public function store(Request $request)
    {
        $l = app(GestionLotes::class)->guardar($request->all());

        return redirect()->route('inventario.lotes.show', ['id' => $l->id_lote, 'ambito' => $request->input('ambito', 'inventario')])->with('success', 'Lote registrado. Agregue existencias mediante compra o movimiento.');
    }

    public function update(Request $request, int $id)
    {
        app(GestionLotes::class)->guardar($request->all(), Lote::findOrFail($id));

        return back()->with('success', 'Lote corregido con auditoría.');
    }
}
