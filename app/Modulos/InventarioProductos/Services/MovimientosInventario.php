<?php

namespace App\Modulos\InventarioProductos\Services;

use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\CajaPagos\Services\Moneda;
use App\Modulos\InventarioProductos\Models\Lote;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\InventarioProductos\Models\UsoProductoAtencion;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class MovimientosInventario
{
    public function manual(array $datos, string $modulo = 'inventario'): array
    {
        AccesoInventario::admin($modulo);
        $v = Validator::make($datos, [
            'id_producto' => ['required', 'integer', 'exists:productos,id_producto'], 'id_lote' => ['nullable', 'integer', 'exists:lotes,id_lote'],
            'tipo_movimiento' => ['required', 'in:ENTRADA,SALIDA'], 'cantidad' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'],
            'motivo' => ['required', 'in:AJUSTE,BAJA_VENCIMIENTO,BAJA_DANO'], 'justificacion' => ['required', 'string', 'max:1000'],
            'id_movimiento_origen' => ['nullable', 'integer', 'exists:movimiento_inventarios,id_movimiento'],
            'numero_lote' => ['nullable', 'string', 'max:50'], 'fecha_vencimiento' => ['nullable', 'date_format:Y-m-d'],
        ])->validate();

        return app(OperacionInventario::class)->ejecutar('MOVIMIENTO', array_merge($v, ['modulo' => $modulo, 'clave_operacion' => $datos['clave_operacion'] ?? null]), function ($op) use ($v, $modulo) {
            $p = Producto::whereKey($v['id_producto'])->lockForUpdate()->firstOrFail();
            AccesoInventario::modulo($p, $modulo, true);
            if (! empty($v['id_movimiento_origen']) && ! $p->movimientoInventarios()->whereKey($v['id_movimiento_origen'])->exists()) {
                throw ValidationException::withMessages(['id_movimiento_origen' => 'El movimiento de origen pertenece a otro producto.']);
            }
            $lote = $v['id_lote'] ?? null;
            if ($v['tipo_movimiento'] === 'ENTRADA' && ! $lote && ! empty($v['numero_lote'])) {
                $lote = app(GestionLotes::class)->obtener($p, $v)->id_lote;
            }
            if ($v['motivo'] !== 'AJUSTE' && $v['tipo_movimiento'] !== 'SALIDA') {
                throw ValidationException::withMessages(['tipo_movimiento' => 'Una baja debe ser una salida.']);
            }
            if ($v['motivo'] === 'BAJA_VENCIMIENTO') {
                $l = Lote::whereKey($lote)->where('id_producto', $p->id_producto)->first();
                if (! $l || ! $l->fecha_vencimiento || substr($l->fecha_vencimiento, 0, 10) >= today()->toDateString()) {
                    throw ValidationException::withMessages(['id_lote' => 'La baja por vencimiento requiere un lote vencido del producto.']);
                }
            }
            $cantidad = Moneda::centavos($v['cantidad']) * ($v['tipo_movimiento'] === 'SALIDA' ? -1 : 1);
            $m = app(Existencias::class)->registrar($p, $cantidad, $lote, $v['motivo'], ['justificacion' => $v['justificacion'], 'id_movimiento_origen' => $v['id_movimiento_origen'] ?? null, 'id_operacion' => $op]);
            AuditService::log('REGISTRAR_MOVIMIENTO', 'INVENTARIO', ['cantidad' => $m->cantidad, 'motivo' => $v['justificacion']], $m);

            return ['id_movimiento' => $m->id_movimiento];
        });
    }

    public function regularizar(array $datos): array
    {
        $v = Validator::make($datos, ['id_producto' => ['required', 'integer', 'exists:productos,id_producto'], 'id_lote' => ['required', 'integer', 'exists:lotes,id_lote'], 'cantidad' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'], 'justificacion' => ['required', 'string', 'max:1000']])->validate();

        return app(OperacionInventario::class)->ejecutar('REGULARIZAR', array_merge($v, ['clave_operacion' => $datos['clave_operacion'] ?? null]), function ($op) use ($v) {
            $p = Producto::whereKey($v['id_producto'])->lockForUpdate()->firstOrFail();
            AccesoInventario::catalogo($p);
            if (! $p->uso_catalogo) {
                abort(422, 'Clasifique el producto primero.');
            }
            $c = Moneda::centavos($v['cantidad']);
            $meta = ['justificacion' => $v['justificacion'], 'id_operacion' => $op];
            $salida = app(Existencias::class)->registrar($p, -$c, null, 'REGULARIZACION', $meta, false, true);
            $entrada = app(Existencias::class)->registrar($p, $c, $v['id_lote'], 'REGULARIZACION', $meta, false, true);
            AuditService::log('REGULARIZAR_LOTE', 'INVENTARIO', $v, $entrada);

            return ['id_movimiento' => $entrada->id_movimiento, 'salida' => $salida->id_movimiento];
        });
    }

    public function consumir(array $datos): UsoProductoAtencion
    {
        abort_unless(Auth::user()?->canWriteClinical() && Auth::user()?->canAccessModule('inventario'), 403, 'Se requiere autorización clínica y consulta de inventario.');
        $v = Validator::make($datos, ['id_atencion' => ['required', 'integer', 'exists:atenciones,id_atencion'], 'id_producto' => ['required', 'integer', 'exists:productos,id_producto'], 'id_lote' => ['nullable', 'integer', 'exists:lotes,id_lote'], 'cantidad' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'], 'observaciones' => ['nullable', 'string', 'max:1000']])->validate();
        $r = app(OperacionInventario::class)->ejecutar('CONSUMO', array_merge($v, ['clave_operacion' => $datos['clave_operacion'] ?? null]), function ($op) use ($v) {
            $a = Atencion::whereKey($v['id_atencion'])->lockForUpdate()->firstOrFail();
            if ($a->estado !== 'EN_CURSO' || (! $a->atencionVeterinaria()->exists() && ! $a->atencionEstetica()->exists())) {
                throw ValidationException::withMessages(['id_atencion' => 'Seleccione una atención veterinaria o estética en curso.']);
            }
            $p = Producto::whereKey($v['id_producto'])->lockForUpdate()->firstOrFail();
            AccesoInventario::modulo($p, 'inventario');
            $uso = UsoProductoAtencion::create($v);
            app(Existencias::class)->salida($p, Moneda::centavos($v['cantidad']), $v['id_lote'] ?? null, 'USO_ATENCION', ['id_uso' => $uso->id_uso, 'id_operacion' => $op, 'justificacion' => $v['observaciones'] ?? null]);
            AuditService::log('CONSUMIR_PRODUCTO', 'INVENTARIO', ['atencion' => $a->id_atencion, 'cantidad' => $v['cantidad']], $uso);

            return ['id_uso' => $uso->id_uso];
        });

        return UsoProductoAtencion::findOrFail($r['id_uso']);
    }
}
