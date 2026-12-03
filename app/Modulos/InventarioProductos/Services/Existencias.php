<?php

namespace App\Modulos\InventarioProductos\Services;

use App\Modulos\CajaPagos\Services\Moneda;
use App\Modulos\InventarioProductos\Models\Lote;
use App\Modulos\InventarioProductos\Models\MovimientoInventario;
use App\Modulos\InventarioProductos\Models\Producto;
use Illuminate\Database\Eloquent\Collection;
use Illuminate\Support\Facades\Auth;
use Illuminate\Validation\ValidationException;

class Existencias
{
    public static function requiereLote(Producto $p): bool
    {
        return (bool) $p->control_lotes || $p->tipo === 'MEDICAMENTO';
    }

    public static function saldo(Producto $p, ?int $lote = null, bool $sinLote = false): int
    {
        if ($lote === null && ! $sinLote && array_key_exists('stock_total_calculado', $p->getAttributes())) {
            return Moneda::centavos(number_format((float) $p->stock_total_calculado, 2, '.', ''));
        }
        $q = $p->movimientoInventarios();
        if ($lote !== null) {
            $q->where('id_lote', $lote);
        } elseif ($sinLote) {
            $q->whereNull('id_lote');
        }

        return Moneda::centavos(number_format((float) $q->sum('cantidad'), 2, '.', ''));
    }

    public static function disponible(Producto $p): int
    {
        if ($p->estado !== 'ACTIVO' || ! $p->uso_catalogo) {
            return 0;
        }
        if (! self::requiereLote($p)) {
            return max(0, self::saldo($p));
        }
        if ($p->relationLoaded('lotes') && $p->lotes->every(fn ($l) => array_key_exists('saldo_calculado', $l->getAttributes()))) {
            $lotes = $p->lotes->filter(fn ($l) => $l->estado === 'ACTIVO' && $l->numero_normalizado && $l->fecha_vencimiento && substr($l->fecha_vencimiento, 0, 10) >= today()->toDateString())->map(function ($l) {
                $l->saldo = $l->saldo_calculado;

                return $l;
            });
        } else {
            $lotes = $p->lotes()->where('estado', 'ACTIVO')->whereNotNull('numero_normalizado')->whereDate('fecha_vencimiento', '>=', today())->withSum('movimientoInventarios as saldo', 'cantidad')->get();
        }

        return min(max(0, self::saldo($p)), $lotes->sum(fn ($l) => max(0, Moneda::centavos(number_format((float) $l->saldo, 2, '.', '')))));
    }

    public static function lectura($query)
    {
        return $query->withSum('movimientoInventarios as stock_total_calculado', 'cantidad')->with(['lotes' => fn ($q) => $q->withSum('movimientoInventarios as saldo_calculado', 'cantidad')]);
    }

    public function bloquear(array $ids): Collection
    {
        return Producto::whereIn('id_producto', array_unique($ids))->orderBy('id_producto')->lockForUpdate()->get()->keyBy('id_producto');
    }

    public function registrar(Producto $p, int $cantidad, ?int $lote, string $motivo, array $datos, bool $apto = false, bool $regularizar = false): MovimientoInventario
    {
        if ($cantidad === 0) {
            $this->error('La cantidad debe ser distinta de cero.');
        }
        if (! $p->uso_catalogo) {
            $this->error('Clasifique el producto antes de registrar operaciones.');
        }
        if (self::requiereLote($p) && $lote === null && ! $regularizar) {
            $this->error('Seleccione un lote del producto.');
        }
        $registroLote = null;
        if ($lote !== null) {
            $registroLote = Lote::where('id_producto', $p->id_producto)->whereKey($lote)->lockForUpdate()->first();
            if (! $registroLote) {
                $this->error('El lote no pertenece al producto.');
            }
            if (! $registroLote->numero_normalizado) {
                $this->error('El lote requiere revisión de número o duplicados.');
            }
        }
        if ($cantidad > 0 && ! $regularizar && ($p->estado !== 'ACTIVO' || ($registroLote && ($registroLote->estado !== 'ACTIVO' || ! $registroLote->fecha_vencimiento || substr($registroLote->fecha_vencimiento, 0, 10) < today()->toDateString())))) {
            $this->error('No se puede recibir un producto inactivo o un lote vencido/incompleto.');
        }
        if ($cantidad < 0) {
            $saldo = $lote !== null ? self::saldo($p, $lote) : self::saldo($p, null, $regularizar || self::requiereLote($p));
            if (-$cantidad > $saldo || -$cantidad > self::saldo($p)) {
                $this->error('Existencia insuficiente; no se permite saldo negativo.');
            }
            if ($apto && ($p->estado !== 'ACTIVO' || ($registroLote && ($registroLote->estado !== 'ACTIVO' || ! $registroLote->fecha_vencimiento || substr($registroLote->fecha_vencimiento, 0, 10) < today()->toDateString())))) {
                $this->error('El lote o producto no es apto para uso o venta.');
            }
        }

        return MovimientoInventario::create(array_merge($datos, ['id_producto' => $p->id_producto, 'id_lote' => $lote, 'id_usuario' => Auth::id(), 'fecha_hora' => now(), 'tipo_movimiento' => $cantidad > 0 ? 'ENTRADA' : 'SALIDA', 'cantidad' => Moneda::decimal($cantidad), 'motivo' => $motivo]));
    }

    public function salida(Producto $p, int $cantidad, ?int $lote, string $motivo, array $datos): array
    {
        if ($cantidad <= 0 || $cantidad > self::disponible($p)) {
            $this->error('Existencia apta insuficiente.');
        }
        if (! self::requiereLote($p) || $lote !== null) {
            return [$this->registrar($p, -$cantidad, $lote, $motivo, $datos, true)];
        }
        $movimientos = [];
        $lotes = $p->lotes()->where('estado', 'ACTIVO')->whereNotNull('numero_normalizado')->whereDate('fecha_vencimiento', '>=', today())->orderBy('id_lote')->lockForUpdate()->get()->sortBy([['fecha_vencimiento', 'asc'], ['id_lote', 'asc']]);
        foreach ($lotes as $l) {
            $tomar = min($cantidad, max(0, self::saldo($p, $l->id_lote)));
            if ($tomar > 0) {
                $movimientos[] = $this->registrar($p, -$tomar, $l->id_lote, $motivo, $datos, true);
                $cantidad -= $tomar;
            }
            if ($cantidad === 0) {
                break;
            }
        }
        if ($cantidad > 0) {
            $this->error('Existencia apta insuficiente.');
        }

        return $movimientos;
    }

    private function error(string $mensaje): never
    {
        throw ValidationException::withMessages(['cantidad' => $mensaje]);
    }
}
