<?php

namespace App\Modulos\InventarioProductos\Services;

use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\CajaPagos\Services\Moneda;
use App\Modulos\GestionClinica\Models\Medicamento;
use App\Modulos\InventarioProductos\Models\Producto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class CatalogoProductos
{
    public function guardar(array $datos, string $modulo, ?Producto $actual = null): Producto
    {
        AccesoInventario::admin($modulo);
        if ($actual && $actual->uso_catalogo) {
            AccesoInventario::catalogo($actual);
        }
        $base = $actual?->toArray() ?? ['uso_catalogo' => $modulo === 'petshop' ? 'PETSHOP' : 'MEDICO', 'tipo' => $modulo === 'petshop' ? 'PETSHOP' : 'INSUMO', 'estado' => 'ACTIVO', 'stock_minimo' => '0', 'precio_venta' => '0'];
        $d = array_merge($base, $datos);
        if (isset($datos['control_lotes'])) {
            $d['control_lotes'] = filter_var($datos['control_lotes'], FILTER_VALIDATE_BOOLEAN);
        }
        $v = Validator::make($d, [
            'nombre' => ['required', 'string', 'max:100'], 'tipo' => ['required', 'in:MEDICAMENTO,INSUMO,HERRAMIENTA,ACCESORIO,PETSHOP'],
            'uso_catalogo' => ['required', 'in:MEDICO,PETSHOP,AMBOS'], 'categoria' => ['required', 'string', 'max:50'], 'marca' => ['nullable', 'string', 'max:50'],
            'unidad_medida' => ['required', 'string', 'max:20'], 'descripcion' => ['nullable', 'string', 'max:2000'], 'estado' => ['required', 'in:ACTIVO,INACTIVO'],
            'precio_venta' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'precio_compra' => [! $actual && in_array($d['uso_catalogo'], ['PETSHOP', 'AMBOS']) ? 'required' : 'nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'stock_minimo' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'], 'control_lotes' => ['nullable', 'boolean'],
            'codigo_barra' => ['nullable', 'string', 'max:100', Rule::unique('productos', 'codigo_barra')->ignore($actual?->id_producto, 'id_producto')],
            'stock_inicial' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'lote_numero' => ['nullable', 'string', 'max:50'], 'lote_vencimiento' => ['nullable', 'date_format:Y-m-d'],
            'principio_activo' => ['nullable', 'string', 'max:100'], 'presentacion' => ['nullable', 'string', 'max:50'], 'concentracion' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'], 'unidad_concentracion' => ['nullable', 'string', 'max:20'],
        ])->validate();
        foreach (['inventario' => ['MEDICO', 'AMBOS'], 'petshop' => ['PETSHOP', 'AMBOS']] as $m => $usos) {
            if (in_array($v['uso_catalogo'], $usos, true)) {
                AccesoInventario::admin($m);
            }
        }
        if ($v['tipo'] === 'MEDICAMENTO') {
            $v['control_lotes'] = true;
        }
        $v['control_lotes'] = $v['control_lotes'] ?? false;
        $v['codigo_barra'] = empty($v['codigo_barra']) ? null : trim($v['codigo_barra']);
        $guardar = function (?int $operacion) use ($v, $actual) {
            $p = $actual ? Producto::whereKey($actual->id_producto)->lockForUpdate()->firstOrFail() : new Producto;
            $antes = $p->exists ? $p->toArray() : null;
            if ($p->exists && $p->movimientoInventarios()->exists()) {
                if ($p->unidad_medida !== $v['unidad_medida']) {
                    throw ValidationException::withMessages(['unidad_medida' => 'La unidad no puede cambiar con movimientos registrados.']);
                }
                if (isset($v['stock_inicial']) && Moneda::centavos($v['stock_inicial']) !== 0) {
                    throw ValidationException::withMessages(['stock_inicial' => 'Utilice un movimiento para modificar la existencia.']);
                }
                if (Existencias::requiereLote($p) && ! $v['control_lotes'] && Existencias::saldo($p) !== 0) {
                    throw ValidationException::withMessages(['control_lotes' => 'No desactive el control de lotes con existencia registrada.']);
                }
            }
            $campos = array_intersect_key($v, array_flip(['nombre', 'tipo', 'uso_catalogo', 'categoria', 'marca', 'unidad_medida', 'descripcion', 'estado', 'precio_venta', 'precio_compra', 'stock_minimo', 'control_lotes', 'codigo_barra']));
            $p->fill($campos)->save();
            if ($v['tipo'] === 'MEDICAMENTO') {
                $med = array_intersect_key($v, array_flip(['principio_activo', 'presentacion', 'concentracion', 'unidad_concentracion']));
                Medicamento::updateOrCreate(['id_producto' => $p->id_producto], $med);
            }
            $cantidad = Moneda::centavos($v['stock_inicial'] ?? '0');
            if (! $actual && $cantidad > 0) {
                $lote = null;
                if (Existencias::requiereLote($p)) {
                    $lote = app(GestionLotes::class)->obtener($p, ['numero_lote' => $v['lote_numero'] ?? null, 'fecha_vencimiento' => $v['lote_vencimiento'] ?? null])->id_lote;
                }
                app(Existencias::class)->registrar($p, $cantidad, $lote, 'INICIAL', ['id_operacion' => $operacion, 'justificacion' => 'Existencia inicial al registrar el producto']);
            }
            AuditService::log($actual ? 'EDITAR_PRODUCTO' : 'CREAR_PRODUCTO', 'INVENTARIO', ['antes' => $antes, 'despues' => $p->toArray()], $p);

            return ['id_producto' => $p->id_producto];
        };
        $r = $actual ? DB::transaction(fn () => $guardar(null)) : app(OperacionInventario::class)->ejecutar('PRODUCTO_'.$modulo, array_merge($v, ['clave_operacion' => $datos['clave_operacion'] ?? null]), $guardar);

        return Producto::findOrFail($r['id_producto']);
    }
}
