<?php

namespace App\Modulos\CajaPagos\Services;

use App\Modulos\AdministracionSeguridad\Models\Cuenta;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\CajaPagos\Models\DetallePago;
use App\Modulos\CajaPagos\Models\MetodoPago;
use App\Modulos\CajaPagos\Models\Pago;
use App\Modulos\CajaPagos\Models\PagoAtencion;
use App\Modulos\CajaPagos\Models\PagoPayPal;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class PagoPayPalService
{
    public function __construct(private PayPalClient $client) {}

    public function crear(Atencion $atencion, string $monto, int $idUsuario, ?string $observaciones = null): PagoPayPal
    {
        $this->requireConfiguration();
        $centavos = $this->centavos($monto);
        $tasa = (string) config('paypal.bob_per_usd');
        $tasaMicros = (int) round((float) $tasa * 1000000);
        $usdCentavos = (int) round($centavos * 1000000 / $tasaMicros);
        if ($centavos < 1 || $usdCentavos < 1 || $usdCentavos > 9999999999) {
            throw ValidationException::withMessages(['monto' => 'El importe convertido debe estar entre USD 0,01 y USD 99.999.999,99.']);
        }

        $intento = DB::transaction(function () use ($atencion, $centavos, $usdCentavos, $tasa, $idUsuario, $observaciones) {
            $atencion = Atencion::whereKey($atencion->getKey())->lockForUpdate()->firstOrFail();
            if ($centavos > (int) round($atencion->saldo_pendiente * 100)) {
                throw ValidationException::withMessages(['monto' => 'El importe no puede superar el saldo pendiente de la atención.']);
            }
            // Un intento existente se recupera desde el historial, sin emitir otra orden.
            if (PagoPayPal::where('id_atencion', $atencion->getKey())->whereNull('id_pago')
                ->whereIn('estado', ['CREADO', 'PENDIENTE'])->exists()) {
                throw ValidationException::withMessages(['monto' => 'Esta atención ya tiene un enlace pendiente. Consulta su estado en el historial de PayPal.']);
            }

            return PagoPayPal::create([
                'id' => (string) Str::uuid(),
                'token_acceso' => Str::random(64),
                'id_usuario' => $idUsuario,
                'id_atencion' => $atencion->getKey(),
                'monto_bob' => $this->decimal($centavos),
                'monto_usd' => $this->decimal($usdCentavos),
                'tipo_cambio' => $tasa,
                'estado' => 'CREADO',
                'observaciones' => $observaciones,
            ]);
        });

        // Si la red falla, el UUID persiste para recuperar la misma orden idempotente.
        return $this->prepararOrden($intento);
    }

    public function sincronizar(PagoPayPal $intento): PagoPayPal
    {
        $this->requireConfiguration();
        $intento->refresh();
        if ($intento->id_pago !== null) {
            return $intento;
        }
        if (! $intento->proveedor_order_id) {
            return $this->prepararOrden($intento);
        }

        $order = $this->client->getOrder($intento->proveedor_order_id);
        $unit = $this->validarOrden($intento, $order);
        if (($order['status'] ?? '') === 'VOIDED') {
            return DB::transaction(function () use ($intento) {
                $locked = PagoPayPal::whereKey($intento->id)->lockForUpdate()->firstOrFail();
                if ($locked->id_pago === null) {
                    $locked->update(['estado' => 'DENEGADO']);
                }

                return $locked;
            });
        }
        $merchant = $unit['payee']['merchant_id'];
        if (($order['status'] ?? '') === 'APPROVED' && empty($unit['payments']['captures'])) {
            $this->client->captureOrder($intento->proveedor_order_id, 'capture-'.$intento->id);
            // La captura puede devolver una representación parcial; consultar la orden completa.
            $order = $this->client->getOrder($intento->proveedor_order_id);
            $unit = $this->validarOrden($intento, $order);
            if (($unit['payee']['merchant_id'] ?? null) !== $merchant) {
                $this->inconsistente();
            }
        }

        $captures = $unit['payments']['captures'] ?? [];
        if (empty($captures)) {
            if (($order['status'] ?? '') === 'COMPLETED') {
                $this->inconsistente();
            }

            return $intento;
        }
        if (! is_array($captures) || count($captures) !== 1 || ! is_array($captures[0] ?? null)) {
            $this->inconsistente();
        }
        $capture = $captures[0];
        if (! is_string($capture['id'] ?? null) || ! preg_match('/^[A-Za-z0-9]{1,64}$/D', $capture['id'])) {
            $this->inconsistente();
        }
        $this->validarImporte($intento, $capture['amount'] ?? []);
        $status = $capture['status'] ?? '';
        if ($status !== 'COMPLETED') {
            return DB::transaction(function () use ($intento, $status) {
                $locked = PagoPayPal::whereKey($intento->id)->lockForUpdate()->firstOrFail();
                if ($locked->id_pago === null) {
                    $reembolsado = in_array($status, ['REFUNDED', 'PARTIALLY_REFUNDED'], true);
                    $locked->update([
                        'estado' => $reembolsado ? 'REVISION' : (in_array($status, ['DENIED', 'DECLINED', 'FAILED'], true) ? 'DENEGADO' : 'PENDIENTE'),
                        'detalle_revision' => $reembolsado ? 'PayPal informa un reembolso anterior a la primera confirmación. Requiere conciliación manual; no se registró ingreso.' : null,
                    ]);
                }

                return $locked;
            });
        }
        if (($order['status'] ?? '') !== 'COMPLETED' || ($capture['final_capture'] ?? null) !== true) {
            $this->inconsistente();
        }

        return $this->registrar($intento, $capture['id']);
    }

    private function prepararOrden(PagoPayPal $intento): PagoPayPal
    {
        $parameters = ['id' => $intento->id, 'token' => $intento->token_acceso];
        $order = $this->client->createOrder($intento, route('caja.paypal.return', $parameters), route('caja.paypal.cancel', $parameters));
        $orderId = $order['id'] ?? '';
        if (! is_string($orderId) || ! preg_match('/^[A-Za-z0-9]{1,64}$/D', $orderId)) {
            $this->inconsistente();
        }
        $approvalUrl = $this->client->approvalUrl($order);

        return DB::transaction(function () use ($intento, $orderId, $approvalUrl) {
            $locked = PagoPayPal::whereKey($intento->id)->lockForUpdate()->firstOrFail();
            if ($locked->proveedor_order_id && $locked->proveedor_order_id !== $orderId) {
                $this->inconsistente();
            }
            if ($locked->id_pago === null) {
                $locked->update(['proveedor_order_id' => $orderId, 'approval_url' => $approvalUrl, 'estado' => 'PENDIENTE']);
            }

            return $locked;
        });
    }

    private function validarOrden(PagoPayPal $intento, array $order): array
    {
        $units = $order['purchase_units'] ?? [];
        if (($order['id'] ?? null) !== $intento->proveedor_order_id || ($order['intent'] ?? '') !== 'CAPTURE'
            || ! is_array($units) || count($units) !== 1 || ! is_array($units[0] ?? null)) {
            $this->inconsistente();
        }
        $unit = $units[0];
        if (($unit['reference_id'] ?? null) !== $intento->id || ($unit['custom_id'] ?? null) !== $intento->id
            || ! is_string($unit['payee']['merchant_id'] ?? null) || $unit['payee']['merchant_id'] === '') {
            $this->inconsistente();
        }
        $this->validarImporte($intento, $unit['amount'] ?? []);

        return $unit;
    }

    private function validarImporte(PagoPayPal $intento, mixed $amount): void
    {
        if (! is_array($amount) || ($amount['currency_code'] ?? '') !== 'USD'
            || ! is_string($amount['value'] ?? null)
            || $this->centavos($amount['value']) !== $this->centavos($intento->monto_usd)) {
            $this->inconsistente();
        }
    }

    private function registrar(PagoPayPal $intento, string $captureId): PagoPayPal
    {
        return app(ControlCaja::class)->ejecutar(function () use ($intento, $captureId) {
            $locked = PagoPayPal::whereKey($intento->id)->lockForUpdate()->firstOrFail();
            if ($locked->id_pago !== null) {
                return $locked;
            }
            $atencion = Atencion::with('paciente')->whereKey($locked->id_atencion)->lockForUpdate()->firstOrFail();
            $propietario = $atencion->paciente?->id_propietario;
            $cuenta = $propietario ? Cuenta::firstOrCreate(['id_propietario' => $propietario], [
                'fecha_apertura' => now()->toDateString(), 'estado' => 'ACTIVA',
            ]) : null;
            $metodo = MetodoPago::firstOrCreate(['nombre' => 'PAYPAL SANDBOX'], ['estado' => 'ACTIVO']);
            $pago = Pago::create([
                'id_cuenta' => $cuenta?->id_cuenta,
                'fecha_hora' => now(),
                'estado' => 'COMPLETADO',
                'observaciones' => 'PRUEBA PAYPAL SANDBOX — dinero ficticio. '.$locked->observaciones,
            ] + app(SesionesCaja::class)->datosMovimiento(false));
            DetallePago::create([
                'id_pago' => $pago->id_pago, 'id_metodo_pago' => $metodo->id_metodo_pago,
                'monto' => $locked->monto_bob, 'referencia' => 'SANDBOX:'.$captureId,
            ]);

            $aplicable = $this->centavos($locked->monto_bob) <= (int) round($atencion->saldo_pendiente * 100);
            if ($aplicable) {
                PagoAtencion::create([
                    'id_pago' => $pago->id_pago, 'id_atencion' => $atencion->id_atencion, 'monto_aplicado' => $locked->monto_bob, 'descuento_aplicado' => '0.00',
                ]);
            }
            $locked->update([
                'id_pago' => $pago->id_pago,
                'proveedor_capture_id' => $captureId,
                'estado' => $aplicable ? 'COMPLETADO' : 'REVISION',
                'detalle_revision' => $aplicable ? null : 'El saldo cambió después de generar el enlace. Ingreso registrado, sin aplicar a la atención; requiere conciliación manual.',
            ]);

            return $locked;
        });
    }

    private function centavos(string $value): int
    {
        if (! preg_match('/^\d{1,8}(?:\.\d{1,2})?$/D', $value)) {
            throw ValidationException::withMessages(['monto' => 'El importe debe ser positivo y tener como máximo dos decimales.']);
        }
        [$entero, $decimal] = array_pad(explode('.', $value, 2), 2, '');

        return ((int) $entero) * 100 + (int) str_pad($decimal, 2, '0');
    }

    private function decimal(int $centavos): string
    {
        return intdiv($centavos, 100).'.'.str_pad((string) ($centavos % 100), 2, '0', STR_PAD_LEFT);
    }

    private function requireConfiguration(): void
    {
        if (! $this->client->isConfigured()) {
            throw ValidationException::withMessages(['paypal' => 'Configura PayPal Sandbox y la tasa de prueba en el servidor antes de continuar.']);
        }
    }

    private function inconsistente(): never
    {
        throw ValidationException::withMessages(['paypal' => 'PayPal devolvió datos que no coinciden con este intento. No se registró un nuevo ingreso; solicita revisión.']);
    }
}
