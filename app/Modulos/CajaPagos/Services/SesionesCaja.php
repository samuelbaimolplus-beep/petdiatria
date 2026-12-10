<?php

namespace App\Modulos\CajaPagos\Services;

use App\Modulos\AdministracionSeguridad\Models\AuditoriaLog;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\CajaPagos\Models\CierreCaja;
use App\Modulos\CajaPagos\Models\DevolucionPago;
use App\Modulos\CajaPagos\Models\EgresoCaja;
use App\Modulos\CajaPagos\Models\Pago;
use App\Modulos\CajaPagos\Models\SesionCaja;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;

class SesionesCaja
{
    public static function disponible(): bool
    {
        $request = app()->bound('request') ? request() : null;
        if ($request?->attributes->has('sesiones_caja_disponibles')) {
            return $request->attributes->get('sesiones_caja_disponibles');
        }
        $disponible = Schema::hasTable('sesiones_caja');
        $request?->attributes->set('sesiones_caja_disponibles', $disponible);

        return $disponible;
    }

    public function actual(): ?SesionCaja
    {
        return self::disponible() ? SesionCaja::with('responsable.persona')->whereNull('cierre')->first() : null;
    }

    public function puedeAbrir(Usuario $usuario): bool
    {
        return $usuario->hasRole(['SUPER_ADMIN', 'ADMIN', 'RECEPCION']) && $usuario->canAccessModule('caja', 'write');
    }

    public function abrir(Usuario $usuario, array $datos): SesionCaja
    {
        abort_unless(self::disponible(), 503);
        abort_unless($this->puedeAbrir($usuario), 403);

        return app(ControlCaja::class)->ejecutar(function () use ($usuario, $datos) {
            if ($this->actual()) {
                throw ValidationException::withMessages(['caja' => 'Ya existe una caja abierta.']);
            }
            $sesion = SesionCaja::create([
                'id_responsable' => $usuario->getKey(), 'apertura' => now(),
                'monto_inicial' => Moneda::decimal(Moneda::centavos($datos['monto_inicial'])),
                'observaciones' => $datos['observaciones'] ?? null,
            ]);
            AuditService::log('ABRIR_CAJA', 'CAJA', ['monto_inicial' => $sesion->monto_inicial], $sesion);

            return $sesion;
        });
    }

    public static function efectivo(?string $metodo): bool
    {
        return str_contains(mb_strtoupper((string) $metodo), 'EFECTIVO');
    }

    // Llamar dentro del bloqueo de ControlCaja junto al movimiento.
    public function sesionMovimiento(bool $requiereEfectivo): ?int
    {
        if (! self::disponible()) {
            return null;
        }
        $id = SesionCaja::whereNull('cierre')->value('id');
        if ($requiereEfectivo && ! $id && SesionCaja::exists()) {
            throw ValidationException::withMessages(['caja' => 'Abre la caja antes de registrar un movimiento de efectivo.']);
        }

        return $id;
    }

    public function datosMovimiento(bool $requiereEfectivo): array
    {
        $id = $this->sesionMovimiento($requiereEfectivo);

        return $id ? ['id_sesion_caja' => $id] : [];
    }

    public function validarDetalle(Pago $pago, bool $efectivo): void
    {
        if ($pago->id_cierre) {
            throw ValidationException::withMessages(['caja' => 'El pago ya está consolidado.']);
        }
        $sesion = $this->sesionMovimiento($efectivo);
        if ($pago->id_sesion_caja !== null && (int) $pago->id_sesion_caja !== $sesion) {
            throw ValidationException::withMessages(['caja' => 'El pago pertenece a otra sesión.']);
        }
        if ($sesion && $efectivo && ! $pago->id_sesion_caja) {
            throw ValidationException::withMessages(['caja' => 'El pago se originó fuera de esta sesión. Registra el nuevo cobro en efectivo por separado.']);
        }
    }

    public function ultimoConteo(SesionCaja $sesion): ?AuditoriaLog
    {
        return AuditoriaLog::where('accion', 'REGISTRAR_CONTEO_CAJA')->where('resultado', 'EXITO')
            ->where('entidad_tipo', SesionCaja::class)->where('entidad_id', (string) $sesion->getKey())
            ->latest('id')->first();
    }

    public function registrarConteo(Usuario $usuario, int $id, array $datos): void
    {
        abort_unless($this->puedeAbrir($usuario), 403);

        app(ControlCaja::class)->ejecutar(function () use ($id, $datos) {
            $sesion = $this->actual();
            if (! $sesion || $sesion->getKey() !== $id) {
                throw ValidationException::withMessages(['caja' => 'La apertura ya no está vigente.']);
            }
            $resumen = $this->resumen($sesion);
            $contado = Moneda::centavos($datos['efectivo_contado']);
            $detalle = [
                'contado' => $contado, 'diferencia' => $contado - $resumen['esperado'],
                'huella' => $resumen['huella'], 'observaciones' => $datos['observaciones'] ?? null,
            ];
            $anterior = $this->ultimoConteo($sesion);
            if ($anterior && array_intersect_key($anterior->detalles, $detalle) == $detalle) {
                return;
            }
            abort_unless(AuditService::log('REGISTRAR_CONTEO_CAJA', 'CAJA', $detalle, $sesion), 503);
        });
    }

    public function resumen(SesionCaja $sesion): array
    {
        $pagos = Pago::with('detallePagos.metodoPago')->where('id_sesion_caja', $sesion->getKey())->orderBy('id_pago')->get();
        $egresos = EgresoCaja::where('id_sesion_caja', $sesion->getKey())->orderBy('id_egreso')->get();
        $devoluciones = DevolucionPago::with('pago.detallePagos.metodoPago')->where('id_sesion_caja', $sesion->getKey())->orderBy('id_devolucion')->get();
        $metodos = [];
        $ingresos = $efectivo = $reintegros = $reintegrosEfectivo = 0;

        foreach ($pagos->where('estado', '!=', 'ANULADO') as $pago) {
            foreach ($pago->detallePagos as $detalle) {
                $id = $detalle->id_metodo_pago;
                $nombre = $detalle->metodoPago?->nombre ?? 'Sin método';
                $monto = Moneda::centavos($detalle->monto);
                $metodos[$id] ??= ['id_metodo_pago' => $id, 'metodo' => $nombre, 'centavos' => 0];
                $metodos[$id]['centavos'] += $monto;
                $ingresos += $monto;
                $efectivo += self::efectivo($nombre) ? $monto : 0;
            }
        }

        foreach ($devoluciones as $d) {
            if ($d->estado === 'ANULADO' && (int) $d->pago?->id_sesion_caja === $sesion->getKey()) {
                continue; // El pago ya se excluyó del ingreso de esta misma sesión.
            }
            $reintegros += Moneda::centavos($d->monto);
            $detalles = $d->pago?->detallePagos ?? collect();
            $reintegrosEfectivo += $d->estado === 'ANULADO'
                ? $detalles->filter(fn ($p) => self::efectivo($p->metodoPago?->nombre))->sum(fn ($p) => Moneda::centavos($p->monto))
                : ($detalles->contains(fn ($p) => self::efectivo($p->metodoPago?->nombre)) ? Moneda::centavos($d->monto) : 0);
        }
        $salidasEfectivo = $egresos->sum(fn ($e) => Moneda::centavos($e->monto));
        $salidas = $salidasEfectivo + $reintegros;
        $esperado = Moneda::centavos($sesion->monto_inicial) + $efectivo - $salidasEfectivo - $reintegrosEfectivo;
        $huella = hash('sha256', json_encode([$sesion->getKey(), $esperado, $pagos->toArray(), $egresos->toArray(), $devoluciones->toArray()]));

        return compact('pagos', 'egresos', 'devoluciones', 'metodos', 'ingresos', 'salidas', 'esperado', 'huella');
    }

    public function cerrar(Usuario $usuario, int $id, array $datos): CierreCaja
    {
        app(CierrePeriodo::class)->autorizar($usuario);

        return app(ControlCaja::class)->ejecutar(function () use ($usuario, $id, $datos) {
            $sesion = $this->actual();
            if (! $sesion || $sesion->getKey() !== $id) {
                throw ValidationException::withMessages(['caja' => 'La apertura ya no está vigente.']);
            }
            $r = $this->resumen($sesion);
            if (! hash_equals($r['huella'], $datos['huella'])) {
                throw ValidationException::withMessages(['huella' => 'Los movimientos cambiaron. Actualiza el arqueo antes de confirmar.']);
            }
            $diferencia = Moneda::centavos($datos['efectivo_contado']) - $r['esperado'];
            if ($diferencia !== 0 && ! filled($datos['justificacion_diferencia'] ?? null)) {
                throw ValidationException::withMessages(['justificacion_diferencia' => 'Justifica la diferencia antes de autorizar el cierre.']);
            }
            $ahora = now();
            $cierre = CierreCaja::create([
                'id_sesion_caja' => $id, 'id_usuario' => $usuario->getKey(), 'fecha_hora_apertura' => $sesion->apertura,
                'fecha_hora_cierre' => $ahora, 'periodo_desde' => $sesion->apertura, 'periodo_hasta' => $ahora,
                'total_registrado' => Moneda::decimal($r['ingresos'] - $r['salidas']), 'total_ingresos' => Moneda::decimal($r['ingresos']),
                'total_egresos' => Moneda::decimal($r['salidas']), 'efectivo_esperado' => Moneda::decimal($r['esperado']),
                'efectivo_contado' => $datos['efectivo_contado'], 'diferencia' => Moneda::decimal($diferencia),
                'observaciones' => $datos['observaciones'] ?? null,
                'justificacion_diferencia' => $diferencia ? $datos['justificacion_diferencia'] : null, 'huella' => $r['huella'],
            ]);
            foreach ($r['metodos'] as $m) {
                DB::table('cierre_metodos')->insert([
                    'id_cierre' => $cierre->getKey(), 'id_metodo_pago' => $m['id_metodo_pago'],
                    'metodo' => $m['metodo'], 'total' => Moneda::decimal($m['centavos']),
                ]);
            }
            Pago::where('id_sesion_caja', $id)->update(['id_cierre' => $cierre->getKey()]);
            EgresoCaja::where('id_sesion_caja', $id)->update(['id_cierre' => $cierre->getKey()]);
            $sesion->update(['cierre' => $ahora]);
            AuditService::log('CERRAR_SESION_CAJA', 'CAJA', ['sesion' => $id, 'diferencia' => $cierre->diferencia], $cierre);

            return $cierre;
        });
    }
}
