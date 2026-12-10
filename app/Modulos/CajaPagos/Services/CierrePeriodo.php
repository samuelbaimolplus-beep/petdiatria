<?php

namespace App\Modulos\CajaPagos\Services;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\CajaPagos\Models\CierreCaja;
use App\Modulos\CajaPagos\Models\EgresoCaja;
use App\Modulos\CajaPagos\Models\Pago;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class CierrePeriodo
{
    public function autorizar(Usuario $usuario): void
    {
        $motivo = $this->motivoDenegacion($usuario);
        abort_if($motivo !== null, 403, $motivo ?? '');
    }

    public function puedeCerrar(Usuario $usuario): bool
    {
        return $this->motivoDenegacion($usuario) === null;
    }

    private function motivoDenegacion(Usuario $usuario): ?string
    {
        if (! $usuario->canAccessModule('caja', 'write')) {
            return 'El cierre está reservado a administración autorizada.';
        }
        if ($usuario->hasRole('SUPER_ADMIN')) {
            return null;
        }
        $roles = \App\Modulos\AdministracionSeguridad\Services\PermisosSistema::rolesEfectivos($usuario)
            ->filter(fn ($rol) => in_array(strtoupper($rol->nombre), ['ADMIN', 'ADMINISTRADOR'], true) && $rol->estado === 'ACTIVO');
        if ($roles->isEmpty()) {
            return 'El cierre está reservado a administración autorizada.';
        }

        if ($roles->every(fn ($r) => $r->permisos_configurados) && ! $usuario->hasPermission('CERRAR_CAJA')) {
            return 'El permiso de cierre fue retirado.';
        }

        return null;
    }

    public function resumen(array $datos): array
    {
        $v = Validator::make($datos, ['desde' => ['required', 'date'], 'hasta' => ['required', 'date', 'after:desde']])->validate();
        $desde = Carbon::parse($v['desde'], 'America/La_Paz');
        $hasta = Carbon::parse($v['hasta'], 'America/La_Paz');
        if ($hasta->greaterThan(now())) {
            throw ValidationException::withMessages(['hasta' => 'El período no puede terminar en el futuro.']);
        }
        $pagos = Pago::with('detallePagos.metodoPago')->whereNull('id_cierre')->where(fn ($q) => $q->whereNull('estado')->orWhere('estado', '!=', 'ANULADO'))->where('fecha_hora', '>=', $desde)->where('fecha_hora', '<', $hasta)->orderBy('id_pago')->get();
        $egresos = EgresoCaja::whereNull('id_cierre')->where('fecha_hora', '>=', $desde)->where('fecha_hora', '<', $hasta)->orderBy('id_egreso')->get();
        if (SesionesCaja::disponible()) {
            $pagos = $pagos->whereNull('id_sesion_caja')->values();
            $egresos = $egresos->whereNull('id_sesion_caja')->values();
        }
        $metodos = [];
        $efectivo = 0;
        $ingresos = 0;
        foreach ($pagos as $pago) {
            foreach ($pago->detallePagos as $detalle) {
                $id = $detalle->id_metodo_pago;
                $nombre = $detalle->metodoPago?->nombre ?? 'Sin método';
                $monto = Moneda::centavos($detalle->monto);
                $metodos[$id] ??= ['id_metodo_pago' => $id, 'metodo' => $nombre, 'centavos' => 0];
                $metodos[$id]['centavos'] += $monto;
                $ingresos += $monto;
                if (SesionesCaja::efectivo($nombre)) {
                    $efectivo += $monto;
                }
            }
        }
        $salidas = $egresos->sum(fn ($e) => Moneda::centavos($e->monto));
        $huella = hash('sha256', json_encode([$desde->toDateTimeString(), $hasta->toDateTimeString(), $pagos->toArray(), $egresos->toArray()]));

        return compact('desde', 'hasta', 'pagos', 'egresos', 'metodos', 'ingresos', 'efectivo', 'salidas', 'huella');
    }

    public function cerrar(Usuario $usuario, array $datos): CierreCaja
    {
        $this->autorizar($usuario);
        $v = Validator::make($datos, ['desde' => ['required', 'date'], 'hasta' => ['required', 'date', 'after:desde'], 'efectivo_contado' => ['required', 'numeric', 'min:0', 'decimal:0,2'], 'huella' => ['required', 'string', 'size:64'], 'observaciones' => ['nullable', 'string', 'max:500']])->validate();

        return app(ControlCaja::class)->ejecutar(function () use ($v, $usuario) {
            $r = $this->resumen($v);
            if (CierreCaja::when(SesionesCaja::disponible(), fn ($q) => $q->whereNull('id_sesion_caja'))->whereNotNull('periodo_desde')->where('periodo_desde', '<', $r['hasta'])->where('periodo_hasta', '>', $r['desde'])->exists()) {
                throw ValidationException::withMessages(['desde' => 'El período se superpone con un cierre existente.']);
            }
            if ($r['pagos']->isEmpty() && $r['egresos']->isEmpty()) {
                throw ValidationException::withMessages(['desde' => 'No hay movimientos pendientes en este período.']);
            }
            if (! hash_equals($r['huella'], $v['huella'])) {
                throw ValidationException::withMessages(['huella' => 'Los movimientos cambiaron. Consulte nuevamente el resumen antes de confirmar.']);
            }
            if (Moneda::centavos($v['efectivo_contado']) !== $r['efectivo'] - $r['salidas']) {
                throw ValidationException::withMessages(['efectivo_contado' => 'Existe diferencia de efectivo. Revise los movimientos antes de cerrar.']);
            }
            $cierre = CierreCaja::create(['id_usuario' => $usuario->id_usuario, 'fecha_hora_apertura' => $r['desde'], 'fecha_hora_cierre' => now(), 'periodo_desde' => $r['desde'], 'periodo_hasta' => $r['hasta'], 'total_registrado' => Moneda::decimal($r['ingresos'] - $r['salidas']), 'total_ingresos' => Moneda::decimal($r['ingresos']), 'total_egresos' => Moneda::decimal($r['salidas']), 'efectivo_esperado' => Moneda::decimal($r['efectivo'] - $r['salidas']), 'efectivo_contado' => $v['efectivo_contado'], 'observaciones' => $v['observaciones'] ?? null, 'huella' => $r['huella']]);
            foreach ($r['metodos'] as $metodo) {
                DB::table('cierre_metodos')->insert(['id_cierre' => $cierre->id_cierre, 'id_metodo_pago' => $metodo['id_metodo_pago'], 'metodo' => $metodo['metodo'], 'total' => Moneda::decimal($metodo['centavos'])]);
            }
            Pago::whereIn('id_pago', $r['pagos']->modelKeys())->update(['id_cierre' => $cierre->id_cierre]);
            EgresoCaja::whereIn('id_egreso', $r['egresos']->modelKeys())->update(['id_cierre' => $cierre->id_cierre]);
            AuditService::log('CIERRE_CAJA', 'CAJA', ['desde' => $r['desde']->toDateTimeString(), 'hasta' => $r['hasta']->toDateTimeString(), 'huella' => $r['huella']], $cierre);

            return $cierre;
        });
    }
}
