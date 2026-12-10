<?php

namespace App\Modulos\Reportes\Http\Controllers\Web;

use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\Reportes\Services\ReporteInventario;
use App\Support\Descargas;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use Illuminate\Validation\Rule;
use Illuminate\View\View;

class InventarioReporteController
{
    public function __invoke(Request $request, ReporteInventario $reporte, ?string $formato = null): Response|View
    {
        abort_unless($reporte::permitido($request->user()), 403);
        $filtros = $request->validate([
            'producto' => ['nullable', 'integer', 'min:1'],
            'lote' => ['nullable', 'integer', 'min:1'],
            'categoria' => ['nullable', 'string', 'max:150'],
            'stock' => ['nullable', Rule::in(array_keys($reporte::STOCK))],
            'vencimiento' => ['nullable', Rule::in(array_keys($reporte::VENCIMIENTO))],
            'horizonte' => ['nullable', Rule::in($reporte::HORIZONTES)],
            'seccion' => ['nullable', Rule::in(['stock', 'lotes'])],
        ]);
        $usos = $reporte::usos($request->user());
        $datos = $reporte->datos($usos, $filtros);
        $verStock = ($filtros['seccion'] ?? null) !== 'lotes';
        $verLotes = ($filtros['seccion'] ?? null) !== 'stock';

        if ($formato) {
            $filas = [];
            if ($verStock) {
                foreach ($datos['stock'] as $p) {
                    $filas[] = ['Stock', $p['codigo'], $p['nombre'], $p['categoria'], $p['disponible'], $p['minimo'], $p['faltante'], null, null, null, $reporte::STOCK[$p['estado']]];
                }
            }
            if ($verLotes) {
                foreach ($datos['lotes'] as $l) {
                    $filas[] = ['Lote', $l['codigo'], $l['nombre'], $l['categoria'], $l['disponible'], null, null, $l['numero_lote'], $l['fecha'], $l['dias'], $reporte::VENCIMIENTO[$l['estado']]];
                }
            }

            return Descargas::reporte('stock-y-vencimientos', 'Stock bajo y próximos vencimientos',
                ['Sección', 'Código', 'Producto', 'Categoría', 'Cantidad', 'Mínimo', 'Faltante', 'Lote', 'Vencimiento', 'Días', 'Estado'],
                $filas, $formato, ['Horizonte' => $datos['horizonte'].' días']);
        }

        $productos = Producto::whereIn('uso_catalogo', $usos)->orderBy('nombre')->get(['id_producto', 'nombre', 'categoria']);
        $categorias = $productos->pluck('categoria')->filter()->unique()->sort();

        return view('reportes.inventario', $datos + compact('productos', 'categorias', 'filtros', 'verStock', 'verLotes'));
    }
}
