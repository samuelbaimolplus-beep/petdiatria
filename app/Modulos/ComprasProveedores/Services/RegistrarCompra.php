<?php

namespace App\Modulos\ComprasProveedores\Services;

use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\CajaPagos\Services\Moneda;
use App\Modulos\ComprasProveedores\Models\Compra;
use App\Modulos\ComprasProveedores\Models\DetalleCompra;
use App\Modulos\ComprasProveedores\Models\Proveedor;
use App\Modulos\InventarioProductos\Services\AccesoInventario;
use App\Modulos\InventarioProductos\Services\Existencias;
use App\Modulos\InventarioProductos\Services\GestionLotes;
use App\Modulos\InventarioProductos\Services\OperacionInventario;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class RegistrarCompra
{
    public function confirmar(array $datos): Compra
    {
        AccesoInventario::admin('compras');
        $v = Validator::make($datos, [
            'id_proveedor' => ['required', 'integer', 'exists:proveedores,id_proveedor'], 'fecha' => ['required', 'date_format:Y-m-d'],
            'items' => ['required', 'array', 'min:1', 'max:100'], 'items.*.id_producto' => ['required', 'integer', 'exists:productos,id_producto'],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'items.*.precio_unitario' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'items.*.lote' => ['nullable', 'string', 'max:50'], 'items.*.fecha_vencimiento' => ['nullable', 'date_format:Y-m-d'],
            'observaciones' => ['nullable', 'string', 'max:1000'],
        ])->validate();
        $r = app(OperacionInventario::class)->ejecutar('COMPRA', array_merge($v, ['clave_operacion' => $datos['clave_operacion'] ?? null]), function ($op) use ($v) {
            $proveedor = Proveedor::whereKey($v['id_proveedor'])->lockForUpdate()->firstOrFail();
            if ($proveedor->estado !== 'ACTIVO') {
                throw ValidationException::withMessages(['id_proveedor' => 'El proveedor no está activo.']);
            }
            if (trim((string) $proveedor->nit) !== '' && ! $proveedor->nit_normalizado) {
                throw ValidationException::withMessages(['id_proveedor' => 'Revise el NIT histórico del proveedor antes de registrar otra compra.']);
            }
            $productos = app(Existencias::class)->bloquear(array_column($v['items'], 'id_producto'));
            $total = 0;
            foreach ($v['items'] as $i) {
                $p = $productos[$i['id_producto']];
                AccesoInventario::catalogo($p);
                if ($p->estado !== 'ACTIVO' || ! $p->uso_catalogo) {
                    throw ValidationException::withMessages(['items' => 'Producto inactivo o pendiente de clasificación.']);
                }
                $total += Moneda::subtotal(Moneda::centavos($i['cantidad']), Moneda::centavos($i['precio_unitario']));
            }
            if ($total > 9999999999) {
                throw ValidationException::withMessages(['items' => 'El total excede el límite del documento.']);
            }
            $compra = Compra::create(['id_proveedor' => $proveedor->id_proveedor, 'fecha_hora' => $v['fecha'].' '.now()->format('H:i:s'), 'estado' => 'COMPLETADA', 'total' => Moneda::decimal($total), 'observaciones' => $v['observaciones'] ?? null]);
            foreach ($v['items'] as $i) {
                $p = $productos[$i['id_producto']];
                $detalle = DetalleCompra::create(['id_compra' => $compra->id_compra, 'id_producto' => $p->id_producto, 'cantidad' => $i['cantidad'], 'precio_unitario' => $i['precio_unitario']]);
                $lote = null;
                if (Existencias::requiereLote($p) || ! empty($i['lote'])) {
                    $lote = app(GestionLotes::class)->obtener($p, ['numero_lote' => $i['lote'] ?? null, 'fecha_vencimiento' => $i['fecha_vencimiento'] ?? null], $detalle->id_detalle_compra)->id_lote;
                }
                app(Existencias::class)->registrar($p, Moneda::centavos($i['cantidad']), $lote, 'COMPRA', ['id_detalle_compra' => $detalle->id_detalle_compra, 'id_operacion' => $op]);
            }
            AuditService::log('CONFIRMAR_COMPRA', 'COMPRAS', ['total' => $compra->total], $compra);

            return ['id_compra' => $compra->id_compra];
        });

        return Compra::findOrFail($r['id_compra']);
    }
}
