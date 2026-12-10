<?php

namespace App\Modulos\Reportes\Services;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\InventarioProductos\Models\Lote;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\InventarioProductos\Services\Existencias;
use Carbon\Carbon;
use Illuminate\Support\Collection;

class ReporteInventario
{
    public const HORIZONTES = [7, 15, 30, 60, 90];

    public const STOCK = ['agotado' => 'Agotado', 'bajo' => 'Stock bajo'];

    public const VENCIMIENTO = ['vencido' => 'Vencido', 'hoy' => 'Vence hoy', 'critico' => 'Crítico', 'proximo' => 'Próximo a vencer'];

    public static function usos(Usuario $usuario): array
    {
        return array_values(array_unique(array_merge(
            $usuario->canAccessModule('inventario') ? ['MEDICO', 'AMBOS'] : [],
            $usuario->canAccessModule('petshop') ? ['PETSHOP', 'AMBOS'] : [],
        )));
    }

    public static function permitido(Usuario $usuario): bool
    {
        return $usuario->canAccessModule('reportes') && self::usos($usuario) !== [];
    }

    public function datos(array $usos, array $filtros = []): array
    {
        $hoy = Carbon::today('America/La_Paz');
        $horizonte = (int) ($filtros['horizonte'] ?? 30);
        $base = Producto::whereIn('uso_catalogo', $usos)
            ->when($filtros['producto'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->when($filtros['categoria'] ?? null, fn ($q, $categoria) => $q->where('categoria', $categoria));

        $stock = Existencias::lectura((clone $base)->where('estado', 'ACTIVO')->whereNotNull('stock_minimo'))->get()
            ->map(function (Producto $producto) {
                $disponible = Existencias::disponible($producto) / 100;
                $minimo = (float) $producto->stock_minimo;

                return $this->producto($producto) + [
                    'disponible' => $disponible, 'minimo' => $minimo,
                    'faltante' => max(0, round($minimo - $disponible, 2)),
                    'estado' => $disponible <= 0 ? 'agotado' : 'bajo',
                ];
            })->filter(fn ($p) => $p['disponible'] <= $p['minimo'])
            ->sortBy([['estado', 'asc'], ['faltante', 'desc'], ['nombre', 'asc']])->values();

        $lotes = Lote::with('producto')->whereIn('id_producto', (clone $base)->select('id_producto'))
            ->when($filtros['lote'] ?? null, fn ($q, $id) => $q->whereKey($id))
            ->whereDate('fecha_vencimiento', '<=', $hoy->copy()->addDays($horizonte))
            ->whereRaw('(SELECT SUM(m.cantidad) FROM movimiento_inventarios m WHERE m.id_lote = lotes.id_lote) > 0')
            ->withSum('movimientoInventarios as saldo', 'cantidad')
            ->orderBy('fecha_vencimiento')->orderBy('id_lote')->get()
            ->map(function (Lote $lote) use ($hoy) {
                $fecha = Carbon::parse($lote->fecha_vencimiento, $hoy->tz)->startOfDay();
                $dias = (int) $hoy->diffInDays($fecha);

                return $this->producto($lote->producto) + [
                    'lote' => $lote->getKey(), 'numero_lote' => $lote->numero_lote,
                    'disponible' => (float) $lote->saldo, 'fecha' => $fecha->toDateString(), 'dias' => $dias,
                    'estado' => match (true) {
                        $dias < 0 => 'vencido',
                        $dias === 0 => 'hoy',
                        $dias <= 7 => 'critico',
                        default => 'proximo',
                    },
                ];
            });

        return [
            'stock' => $this->filtrar($stock, $filtros['stock'] ?? null),
            'lotes' => $this->filtrar($lotes, $filtros['vencimiento'] ?? null),
            'horizonte' => $horizonte,
        ];
    }

    private function producto(Producto $producto): array
    {
        return [
            'producto' => $producto->getKey(), 'codigo' => $producto->codigo_barra ?: '#'.$producto->getKey(),
            'nombre' => $producto->nombre, 'categoria' => $producto->categoria,
        ];
    }

    private function filtrar(Collection $filas, ?string $estado): Collection
    {
        return ($estado ? $filas->where('estado', $estado) : $filas)->values();
    }
}
