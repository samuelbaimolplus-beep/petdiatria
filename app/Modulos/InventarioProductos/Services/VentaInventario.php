<?php

namespace App\Modulos\InventarioProductos\Services;

use App\Modulos\AdministracionSeguridad\Models\Cuenta;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\CajaPagos\Models\DetallePago;
use App\Modulos\CajaPagos\Models\MetodoPago;
use App\Modulos\CajaPagos\Models\Pago;
use App\Modulos\CajaPagos\Models\PagoVenta;
use App\Modulos\CajaPagos\Services\ControlCaja;
use App\Modulos\CajaPagos\Services\DescuentoManual;
use App\Modulos\CajaPagos\Services\Moneda;
use App\Modulos\CajaPagos\Services\SesionesCaja;
use App\Modulos\InventarioProductos\Models\DetalleVenta;
use App\Modulos\InventarioProductos\Models\Venta;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class VentaInventario
{
    public function confirmar(array $datos): Venta
    {
        abort_unless(Auth::user()?->canAccessModule('petshop', 'write') && Auth::user()?->canAccessModule('caja', 'write'), 403);
        $v = Validator::make($datos, [
            'id_propietario' => ['nullable', 'integer', 'exists:propietarios,id_persona'], 'id_metodo_pago' => ['required', 'integer', 'exists:metodos_pago,id_metodo_pago'],
            'items' => ['required', 'array', 'min:1', 'max:100'], 'items.*.id_producto' => ['required', 'integer', 'exists:productos,id_producto'],
            'items.*.cantidad' => ['required', 'numeric', 'gt:0', 'max:99999999.99', 'decimal:0,2'], 'items.*.descuento' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'descuento_general' => ['nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'], 'observaciones' => ['nullable', 'string', 'max:1000'],
        ])->validate();
        if (Moneda::centavos($v['descuento_general'] ?? 0) > 0) {
            DescuentoManual::autorizar(Auth::user(), 'descuento_general');
        }
        foreach ($v['items'] as $indice => $item) {
            if (Moneda::centavos($item['descuento'] ?? 0) > 0) {
                DescuentoManual::autorizar(Auth::user(), "items.{$indice}.descuento");
            }
        }
        $r = app(ControlCaja::class)->ejecutar(fn () => app(OperacionInventario::class)->ejecutar('VENTA', array_merge($v, ['clave_operacion' => $datos['clave_operacion'] ?? null]), function ($op) use ($v) {
            $metodo = MetodoPago::whereKey($v['id_metodo_pago'])->firstOrFail();
            if ($metodo->estado !== 'ACTIVO' || str_contains(strtoupper($metodo->nombre), 'PAYPAL')) {
                throw ValidationException::withMessages(['id_metodo_pago' => 'Seleccione un método manual activo. PayPal se confirma por su flujo de atenciones.']);
            }
            $sesion = app(SesionesCaja::class)->datosMovimiento(SesionesCaja::efectivo($metodo->nombre));
            $productos = app(Existencias::class)->bloquear(array_column($v['items'], 'id_producto'));
            $totales = [];
            $cantidades = [];
            $total = 0;
            foreach ($v['items'] as $idx => $i) {
                $p = $productos[$i['id_producto']];
                AccesoInventario::modulo($p, 'petshop', true);
                $cantidad = Moneda::centavos($i['cantidad']);
                $cantidades[$p->id_producto] = ($cantidades[$p->id_producto] ?? 0) + $cantidad;
                $sub = Moneda::subtotal($cantidad, Moneda::centavos($p->precio_venta ?? '0'));
                $d = Moneda::centavos($i['descuento'] ?? '0');
                if ($d > $sub) {
                    throw ValidationException::withMessages(['items' => 'El descuento supera el subtotal.']);
                }
                $totales[$idx] = $sub - $d;
                $total += $sub - $d;
            }
            foreach ($cantidades as $id => $cantidad) {
                if ($cantidad > Existencias::disponible($productos[$id])) {
                    throw ValidationException::withMessages(['items' => 'Existencia apta insuficiente para la cantidad acumulada del producto.']);
                }
            }
            $total -= Moneda::centavos($v['descuento_general'] ?? '0');
            if ($total <= 0 || $total > 9999999999) {
                throw ValidationException::withMessages(['items' => 'El total de la venta debe ser positivo y estar dentro del límite permitido.']);
            }
            $venta = Venta::create(['id_usuario' => Auth::id(), 'id_propietario' => $v['id_propietario'] ?? null, 'fecha_hora' => now(), 'estado' => 'COMPLETADA', 'total' => Moneda::decimal($total), 'observaciones' => $v['observaciones'] ?? null]);
            foreach ($v['items'] as $i) {
                $p = $productos[$i['id_producto']];
                $detalle = DetalleVenta::create(['id_venta' => $venta->id_venta, 'id_producto' => $p->id_producto, 'cantidad' => $i['cantidad'], 'precio_unitario' => $p->precio_venta, 'descuento' => $i['descuento'] ?? 0]);
                app(Existencias::class)->salida($p, Moneda::centavos($i['cantidad']), null, 'VENTA', ['id_detalle_venta' => $detalle->id_detalle_venta, 'id_operacion' => $op]);
            }
            $cuenta = empty($v['id_propietario']) ? null : Cuenta::firstOrCreate(['id_propietario' => $v['id_propietario']], ['fecha_apertura' => today(), 'estado' => 'ACTIVA']);
            $pago = Pago::create(['id_cuenta' => $cuenta?->id_cuenta, 'fecha_hora' => now(), 'estado' => 'COMPLETADO', 'concepto' => 'Venta Pet Shop #'.$venta->id_venta, 'observaciones' => 'Venta Pet Shop #'.$venta->id_venta] + $sesion);
            DetallePago::create(['id_pago' => $pago->id_pago, 'id_metodo_pago' => $metodo->id_metodo_pago, 'monto' => Moneda::decimal($total)]);
            PagoVenta::create(['id_pago' => $pago->id_pago, 'id_venta' => $venta->id_venta, 'monto_aplicado' => Moneda::decimal($total)]);
            AuditService::log('CONFIRMAR_VENTA', 'PETSHOP', ['total' => $venta->total, 'operacion' => $op], $venta);

            return ['id_venta' => $venta->id_venta];
        }));

        return Venta::findOrFail($r['id_venta']);
    }
}
