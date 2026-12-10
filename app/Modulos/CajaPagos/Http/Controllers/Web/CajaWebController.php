<?php

namespace App\Modulos\CajaPagos\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Cargo;
use App\Modulos\AdministracionSeguridad\Models\Cuenta;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\CajaPagos\Models\AplicacionPago;
use App\Modulos\CajaPagos\Models\CierreCaja;
use App\Modulos\CajaPagos\Models\DetallePago;
use App\Modulos\CajaPagos\Models\DevolucionPago;
use App\Modulos\CajaPagos\Models\EgresoCaja;
use App\Modulos\CajaPagos\Models\MetodoPago;
use App\Modulos\CajaPagos\Models\Pago;
use App\Modulos\CajaPagos\Models\PagoAtencion;
use App\Modulos\CajaPagos\Models\PagoPayPal;
use App\Modulos\CajaPagos\Services\CierrePeriodo;
use App\Modulos\CajaPagos\Services\ControlCaja;
use App\Modulos\CajaPagos\Services\SesionesCaja;
use App\Modulos\CajaPagos\Services\DescuentoManual;
use App\Modulos\CajaPagos\Services\Moneda;
use App\Modulos\CajaPagos\Services\PayPalClient;
use App\Modulos\ClientesMascotas\Models\Propietario;
use Carbon\Carbon;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;
use Illuminate\View\View;

class CajaWebController extends Controller
{
    /**
     * Panel principal de Caja y Pagos con KPIs, filtros e historial.
     */
    public function index(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('caja')) {
            abort(403, 'No tienes permisos para acceder al módulo de caja.');
        }

        $query = Pago::with([
            'cuenta.propietario.persona',
            'detallePagos.metodoPago',
            'pagoAtencions.atencion.paciente',
            'cierreCaja',
            'devoluciones',
        ])->orderByDesc('id_pago');

        // Búsqueda por recibo/ID o nombre de cliente/mascota
        if ($search = $request->input('search')) {
            $query->where(function ($q) use ($search) {
                $q->where('id_pago', 'ilike', "%{$search}%")
                    ->orWhere('observaciones', 'ilike', "%{$search}%")
                    ->orWhereHas('cuenta.propietario.persona', function ($qp) use ($search) {
                        $qp->where('nombre', 'ilike', "%{$search}%")
                            ->orWhere('apellido1', 'ilike', "%{$search}%")
                            ->orWhere('documento', 'ilike', "%{$search}%");
                    })
                    ->orWhereHas('pagoAtencions.atencion.paciente', function ($qpac) use ($search) {
                        $qpac->where('nombre', 'ilike', "%{$search}%");
                    });
            });
        }

        // Filtro por Estado
        if ($estado = $request->input('estado')) {
            $query->where('estado', $estado);
        }

        // Filtro por Método de Pago
        if ($idMetodo = $request->input('id_metodo_pago')) {
            $query->whereHas('detallePagos', function ($q) use ($idMetodo) {
                $q->where('id_metodo_pago', $idMetodo);
            });
        }

        // Filtro por Fecha
        $hoy = Carbon::today()->format('Y-m-d');
        if ($fechaDesde = $request->input('fecha_desde')) {
            $query->whereDate('fecha_hora', '>=', $fechaDesde);
        }
        if ($fechaHasta = $request->input('fecha_hasta')) {
            $query->whereDate('fecha_hora', '<=', $fechaHasta);
        }

        $pagos = $query->paginate(15)->withQueryString();

        // Métodos de pago disponibles
        $metodosPago = MetodoPago::where('estado', 'ACTIVO')->get();

        // KPIs del día
        $pagosHoyQuery = Pago::whereDate('fecha_hora', Carbon::today())
            ->where(function ($q) {
                $q->whereNull('estado')->orWhere('estado', '!=', 'ANULADO');
            });

        $cantidadPagosHoy = (clone $pagosHoyQuery)->count();
        $ingresosHoy = (float) DetallePago::whereHas('pago', function ($q) {
            $q->whereDate('fecha_hora', Carbon::today())
                ->where(function ($qp) {
                    $qp->whereNull('estado')->orWhere('estado', '!=', 'ANULADO');
                });
        })->sum('monto');

        // Desglose por método de hoy
        $desgloseMetodos = DetallePago::with('metodoPago')
            ->whereHas('pago', function ($q) {
                $q->whereDate('fecha_hora', Carbon::today())
                    ->where(function ($qp) {
                        $qp->whereNull('estado')->orWhere('estado', '!=', 'ANULADO');
                    });
            })
            ->select('id_metodo_pago', DB::raw('SUM(monto) as total'))
            ->groupBy('id_metodo_pago')
            ->get();

        // Atenciones pendientes de cobro
        $atencionesPendientesCount = Atencion::where('estado', 'FINALIZADA')
            ->where('total_final', '>', 0)
            ->get()->filter(fn ($atencion) => $atencion->saldo_pendiente > 0)->count();

        // Estado del cierre de caja hoy
        $cierreHoy = CierreCaja::whereDate('fecha_hora_cierre', Carbon::today())->latest('id_cierre')->first();
        $hayPagosSinCierre = Pago::whereNull('id_cierre')
            ->where(function ($q) {
                $q->whereNull('estado')->orWhere('estado', '!=', 'ANULADO');
            })->exists();

        // Control de Egresos de Caja Chica del día
        $egresosHoy = (float) EgresoCaja::whereDate('fecha_hora', Carbon::today())->sum('monto');
        $saldoNetoHoy = $ingresosHoy - $egresosHoy;
        $egresosRecientes = EgresoCaja::with('usuario.persona')->whereDate('fecha_hora', Carbon::today())->orderByDesc('id_egreso')->get();
        $hayEgresosSinCierre = EgresoCaja::whereNull('id_cierre')->exists();

        return view('caja.index', compact(
            'pagos',
            'metodosPago',
            'cantidadPagosHoy',
            'ingresosHoy',
            'egresosHoy',
            'saldoNetoHoy',
            'egresosRecientes',
            'desgloseMetodos',
            'atencionesPendientesCount',
            'cierreHoy',
            'hayPagosSinCierre',
            'hayEgresosSinCierre'
        ));
    }

    /**
     * Formulario para registrar cobro de una atención, producto o cargo directo.
     */
    public function cobroForm(Request $request): View
    {
        abort_unless(Auth::user()->canAccessModule('caja'), 403);
        $atencionSeleccionada = $request->filled('id_atencion') ? Atencion::with(['paciente.propietario.persona', 'atencionServicios.servicio', 'pagoAtencions.pago.detallePagos.metodoPago'])->findOrFail($request->integer('id_atencion')) : null;
        $consulta = Atencion::with(['paciente.propietario.persona', 'atencionServicios.servicio'])->where('total_final', '>', 0);
        if ($request->filled('buscar_atencion')) {
            $texto = '%'.$request->input('buscar_atencion').'%';
            $consulta->where(fn ($q) => $q->whereRaw('CAST(id_atencion AS TEXT) LIKE ?', [$texto])->orWhereHas('paciente', fn ($p) => $p->whereRaw('LOWER(nombre) LIKE ?', [mb_strtolower($texto)])));
        }
        $paginaAtenciones = $consulta->orderByDesc('id_atencion')->paginate(20, ['*'], 'atenciones_pagina')->withQueryString();
        $atencionesPendientes = $paginaAtenciones->getCollection()->filter(fn ($a) => $a->saldo_pendiente > 0)->values();
        if ($atencionSeleccionada && ! $atencionesPendientes->contains('id_atencion', $atencionSeleccionada->id_atencion)) {
            $atencionesPendientes->push($atencionSeleccionada);
        }
        $consultaProp = Propietario::with('persona');
        if ($request->filled('buscar_propietario')) {
            $texto = '%'.mb_strtolower($request->input('buscar_propietario')).'%';
            $consultaProp->whereHas('persona', fn ($q) => $q->whereRaw('LOWER(nombre) LIKE ?', [$texto])->orWhereRaw('LOWER(apellido1) LIKE ?', [$texto])->orWhere('documento', 'like', $texto));
        }
        $propietarios = $consultaProp->paginate(20, ['*'], 'propietarios_pagina')->withQueryString();
        $cargoSeleccionado = $request->filled('id_cargo') ? Cargo::with('cuenta.propietario.persona')->findOrFail($request->integer('id_cargo')) : null;
        $anticipos = Pago::where('es_anticipo', true)->where('estado', 'COMPLETADO')
            ->when($atencionSeleccionada?->paciente?->id_propietario, fn ($q, $id) => $q->whereHas('cuenta', fn ($cuenta) => $cuenta->where('id_propietario', $id)))
            ->when($cargoSeleccionado, fn ($q) => $q->where('id_cuenta', $cargoSeleccionado->id_cuenta))
            ->when(! $cargoSeleccionado && ! $atencionSeleccionada?->paciente?->id_propietario, fn ($q) => $q->whereRaw('1 = 0'))
            ->orderBy('id_pago')->get()->filter(fn ($p) => $p->anticipoDisponibleCentavos() > 0);
        $metodosPago = MetodoPago::where('estado', 'ACTIVO')->get()->reject(fn ($m) => $m->esTarjeta() || str_contains(strtoupper($m->nombre), 'PAYPAL'))->values();
        $paypalConfigurado = app(PayPalClient::class)->isConfigured();
        $paypalTipoCambio = config('paypal.bob_per_usd');

        return view('caja.cobro', compact('atencionSeleccionada', 'atencionesPendientes', 'paginaAtenciones', 'propietarios', 'metodosPago', 'paypalConfigurado', 'paypalTipoCambio', 'cargoSeleccionado', 'anticipos'));
    }

    /**
     * Procesa y registra el cobro de una atención o cuenta en el sistema.
     */
    public function procesarCobro(Request $request): RedirectResponse
    {
        $usuario = Auth::user();
        abort_unless($usuario->canAccessModule('caja', 'write'), 403);
        $v = $request->validate([
            'id_atencion' => ['nullable', 'integer', 'exists:atenciones,id_atencion'],
            'id_cargo' => ['nullable', 'integer', 'exists:cargos,id_cargo', 'prohibits:id_atencion,es_anticipo'],
            'es_anticipo' => ['nullable', 'boolean', 'prohibits:id_atencion,id_cargo'],
            'id_propietario' => ['required_without_all:id_atencion,id_cargo', 'nullable', 'integer', 'exists:propietarios,id_persona'],
            'id_metodo_pago' => ['required', 'integer', Rule::exists('metodos_pago', 'id_metodo_pago')->where('estado', 'ACTIVO')],
            'id_segundo_metodo' => ['required_with:monto_segundo_metodo', 'nullable', 'integer', 'different:id_metodo_pago'],
            'monto_segundo_metodo' => ['required_with:id_segundo_metodo', 'nullable', 'numeric', 'decimal:0,2', 'min:0.01'],
            'monto' => ['required', 'numeric', 'decimal:0,2', 'min:0.01', 'max:99999999.99'],
            'descuento' => ['nullable', 'numeric', 'decimal:0,2', 'min:0', 'max:99999999.99'],
            'motivo_descuento' => ['required_if:descuento,0.01', 'nullable', 'string', 'max:255'],
            'concepto' => ['required_without_all:id_atencion,id_cargo', 'nullable', 'string', 'max:255'],
            'observaciones' => ['nullable', 'string', 'max:500'], 'referencia' => ['nullable', 'string', 'max:100'],
            'clave_operacion' => ['nullable', 'uuid'],
        ]);
        if (($v['descuento'] ?? 0) > 0) {
            DescuentoManual::autorizar($usuario);
        }
        if (($v['descuento'] ?? 0) > 0 && empty($v['motivo_descuento'])) {
            throw ValidationException::withMessages(['motivo_descuento' => 'Indique el motivo del descuento.']);
        }
        $monto = Moneda::centavos($v['monto']);
        $segundoMonto = Moneda::centavos($v['monto_segundo_metodo'] ?? 0);
        if ($segundoMonto >= $monto) {
            throw ValidationException::withMessages(['monto_segundo_metodo' => 'El segundo medio debe cubrir una parte menor al importe total.']);
        }
        $partes = [$v['id_metodo_pago'] => $monto - $segundoMonto];
        if ($segundoMonto) {
            $partes[$v['id_segundo_metodo']] = $segundoMonto;
        }
        foreach (array_keys($partes) as $idMetodo) {
            $metodo = MetodoPago::find($idMetodo);
            if (! $metodo || $metodo->estado !== 'ACTIVO' || $metodo->esTarjeta() || str_contains(strtoupper($metodo->nombre), 'PAYPAL')) {
                throw ValidationException::withMessages(['id_metodo_pago' => 'Use medios de pago manuales habilitados para este cobro.']);
            }
        }
        $clave = $v['clave_operacion'] ?? (string) Str::uuid();
        $huella = hash('sha256', json_encode([$usuario->id_usuario, $v['id_atencion'] ?? null, $v['id_propietario'] ?? null, $v['id_metodo_pago'], Moneda::centavos($v['monto']), Moneda::centavos($v['descuento'] ?? 0), $v['concepto'] ?? null, $v['motivo_descuento'] ?? null, $v['referencia'] ?? null, $v['observaciones'] ?? null, $partes, $v['id_cargo'] ?? null, (bool) ($v['es_anticipo'] ?? false)]));

        return app(ControlCaja::class)->ejecutar(function () use ($v, $clave, $huella, $partes) {
            $previo = Pago::where('clave_operacion', $clave)->first();
            if ($previo) {
                if (! hash_equals((string) $previo->operacion_huella, $huella)) {
                    throw ValidationException::withMessages(['clave_operacion' => 'La solicitud ya se utilizó con otros datos.']);
                }

                return redirect()->route('caja.index')->with('success', "El cobro ya estaba registrado: recibo #{$previo->id_pago}.");
            }
            $atencion = empty($v['id_atencion']) ? null : Atencion::with('paciente')->whereKey($v['id_atencion'])->lockForUpdate()->firstOrFail();
            $cargo = empty($v['id_cargo']) ? null : Cargo::whereKey($v['id_cargo'])->lockForUpdate()->firstOrFail();
            if ($cargo && ($cargo->estado === 'ANULADO' || Moneda::centavos($v['monto']) > $cargo->saldoCentavos())) {
                throw ValidationException::withMessages(['monto' => 'El importe supera el saldo disponible de este cargo.']);
            }
            $idPropietario = $atencion
                ? $atencion->paciente?->id_propietario
                : ($cargo?->cuenta?->id_propietario ?? ($v['id_propietario'] ?? null));
            if (! $idPropietario) {
                throw ValidationException::withMessages(['id_propietario' => 'El cobro debe pertenecer a un propietario registrado.']);
            }
            $monto = Moneda::centavos($v['monto']);
            $descuento = Moneda::centavos($v['descuento'] ?? 0);
            if ($atencion && $monto + $descuento > Moneda::centavos(number_format($atencion->saldo_pendiente, 2, '.', ''))) {
                throw ValidationException::withMessages(['monto' => 'El pago y descuento superan el saldo pendiente.']);
            }
            if (! $atencion && $descuento > 0) {
                throw ValidationException::withMessages(['descuento' => 'Los descuentos se aplican a una atención con saldo registrado.']);
            }
            $cuenta = Cuenta::firstOrCreate(['id_propietario' => $idPropietario], ['fecha_apertura' => now()->toDateString(), 'estado' => 'ACTIVA']);
            $concepto = $v['concepto'] ?? $cargo?->concepto ?? "Cobro de atención #{$atencion->id_atencion}";
            $efectivo = MetodoPago::whereKey(array_keys($partes))->pluck('nombre')->contains(fn ($nombre) => SesionesCaja::efectivo($nombre));
            $sesion = app(SesionesCaja::class)->datosMovimiento($efectivo);
            $pago = Pago::create(['id_cuenta' => $cuenta->id_cuenta, 'es_anticipo' => (bool) ($v['es_anticipo'] ?? false), 'fecha_hora' => now(), 'estado' => 'COMPLETADO', 'concepto' => $concepto, 'observaciones' => $v['observaciones'] ?? $concepto, 'clave_operacion' => $clave, 'operacion_huella' => $huella] + $sesion);
            foreach ($partes as $idMetodo => $importe) {
                DetallePago::create(['id_pago' => $pago->id_pago, 'id_metodo_pago' => $idMetodo, 'monto' => Moneda::decimal($importe), 'referencia' => $v['referencia'] ?? null]);
            }
            if ($cargo) {
                $pago->aplicaciones()->create(['id_cargo' => $cargo->getKey(), 'monto_aplicado' => Moneda::decimal($monto)]);
            }
            if ($atencion) {
                PagoAtencion::create(['id_pago' => $pago->id_pago, 'id_atencion' => $atencion->id_atencion, 'monto_aplicado' => Moneda::decimal($monto), 'descuento_aplicado' => Moneda::decimal($descuento), 'motivo_descuento' => $v['motivo_descuento'] ?? null]);
                $atencion->update(['total_final' => Moneda::decimal(Moneda::centavos($atencion->total_final) - $descuento)]);
            }
            AuditService::log('REGISTRAR_COBRO', 'CAJA', ['descuento' => Moneda::decimal($descuento), 'id_atencion' => $atencion?->id_atencion], $pago);

            return redirect()->route('caja.index')->with('success', "Cobro registrado. Recibo #{$pago->id_pago}.");
        });
    }

    /**
     * Registra un egreso o salida de caja chica.
     */
    public function storeEgreso(Request $request): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('caja')) {
            abort(403, 'No tienes permisos para registrar egresos en caja.');
        }

        $validated = $request->validate([
            'monto' => ['required', 'numeric', 'decimal:0,2', 'min:0.01'],
            'concepto' => ['required', 'string', 'max:255'],
            'categoria' => ['required', 'string', 'max:100'],
            'comprobante' => ['nullable', 'string', 'max:100'],
        ], [
            'monto.required' => 'El monto del egreso es obligatorio.',
            'monto.min' => 'El monto debe ser mayor a 0.',
            'concepto.required' => 'El concepto o motivo del egreso es obligatorio.',
        ]);

        $egreso = app(ControlCaja::class)->ejecutar(fn () => EgresoCaja::create([
            'id_usuario' => $currentUser->id_usuario,
            'monto' => $validated['monto'],
            'concepto' => $validated['concepto'],
            'categoria' => $validated['categoria'],
            'comprobante' => $validated['comprobante'] ?? null,
            'fecha_hora' => now(),
        ] + app(SesionesCaja::class)->datosMovimiento(true)));

        AuditService::log('EGRESO_CAJA', 'CAJA', [
            'id_egreso' => $egreso->id_egreso,
            'monto' => $validated['monto'],
            'concepto' => $validated['concepto'],
            'categoria' => $validated['categoria'],
        ], $egreso);

        return redirect()->route('caja.index')->with('success', 'Egreso de caja chica registrado exitosamente.');
    }

    /**
     * Pantalla de Arqueo y Cierre de Caja del día / turno.
     */
    public function cierreForm(Request $request): View
    {
        $servicio = app(CierrePeriodo::class);
        $servicio->autorizar(Auth::user());
        $desde = $request->input('desde', now()->startOfDay()->format('Y-m-d\TH:i:s'));
        $hasta = $request->input('hasta', now()->format('Y-m-d\TH:i:s'));
        $resumen = $request->has('desde') ? $servicio->resumen(compact('desde', 'hasta')) : null;

        return view('caja.cierre', compact('desde', 'hasta', 'resumen') + ['cierres' => CierreCaja::orderByDesc('id_cierre')->paginate(10)]);
    }

    public function verCierre(int $id): View|\Illuminate\Http\Response
    {
        app(CierrePeriodo::class)->autorizar(Auth::user());

        $datos = ['cierre' => CierreCaja::with('sesion.responsable.persona', 'sesion.devoluciones', 'usuario.persona', 'pagos.detallePagos.metodoPago', 'egresos')->findOrFail($id), 'metodos' => DB::table('cierre_metodos')->where('id_cierre', $id)->get()];
        if (request()->has('formato')) {
            $formato = request()->query('formato');
            abort_unless(is_string($formato) && isset(\App\Support\Descargas::DOCUMENTOS[$formato]), 404);

            return \App\Support\Descargas::detalle('caja.cierre-detalle', $datos, "cierre-{$id}", $formato);
        }

        return view('caja.cierre-detalle', $datos);
    }

    /**
     * Procesa el Cierre de Caja definitivo y arqueo físico previniendo condiciones de carrera (SEC-14).
     */
    public function procesarCierre(Request $request): RedirectResponse
    {
        $cierre = app(CierrePeriodo::class)->cerrar(Auth::user(), $request->all());

        return redirect()->route('caja.cierre.show', $cierre->id_cierre)->with('success', 'Período cerrado. Los movimientos quedaron consolidados.');
    }

    /**
     * Anula o devuelve un pago con registro atómico de auditoría y prevención de carreras (SEC-13).
     */
    public function anularPago(Request $request, Pago $pago): RedirectResponse
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('caja')) {
            abort(403, 'No tienes permisos para acceder al módulo de caja.');
        }

        $validated = $request->validate([
            'motivo' => ['required', 'string', 'min:5', 'max:500'],
        ]);

        return app(ControlCaja::class)->ejecutar(function () use ($pago, $validated, $currentUser) {
            // SEC-13: Bloquear el pago contra modificaciones concurrentes
            /** @var Pago $lockedPago */
            $lockedPago = Pago::lockForUpdate()->findOrFail($pago->id_pago);

            // Idempotencia: Verificar dentro de la transacción bloqueada
            if ($lockedPago->estado === 'ANULADO') {
                return redirect()->route('caja.index')
                    ->with('warning', "El Pago #{$lockedPago->id_pago} ya se encontraba anulado previamente.");
            }

            if (PagoPayPal::where('id_pago', $lockedPago->id_pago)->exists()) {
                return redirect()->route('caja.index')->withErrors([
                    'error' => 'Este cobro fue confirmado por PayPal Sandbox. La anulación local no devuelve fondos; solicita conciliación en el proveedor. No se modificó el recibo.',
                ]);
            }

            // SEC-12: No permitir anular pagos consolidados en cierres de caja previos
            if ($lockedPago->id_cierre !== null) {
                return redirect()->route('caja.index')
                    ->withErrors(['error' => "No se puede anular el Pago #{$lockedPago->id_pago} porque ya forma parte del Cierre de Caja #{$lockedPago->id_cierre}."]);
            }

            if ($lockedPago->es_anticipo && ($lockedPago->aplicaciones()->exists() || $lockedPago->pagoAtencions()->exists())) {
                throw ValidationException::withMessages(['motivo' => 'El anticipo ya fue aplicado y requiere conciliación antes de su anulación.']);
            }
            $atencionIds = $lockedPago->pagoAtencions()->pluck('id_atencion');
            Atencion::whereIn('id_atencion', $atencionIds)->orderBy('id_atencion')->lockForUpdate()->get();

            $aplicaciones = $lockedPago->pagoAtencions()->get();
            if ($aplicaciones->contains(fn ($a) => $a->descuento_aplicado === null)) {
                throw ValidationException::withMessages(['motivo' => 'Cobro histórico: el descuento no es reconstruible. Requiere revisión antes de anular.']);
            }
            foreach ($aplicaciones as $aplicacion) {
                $atencion = Atencion::findOrFail($aplicacion->id_atencion);
                $atencion->update(['total_final' => Moneda::decimal(Moneda::centavos($atencion->total_final) + Moneda::centavos($aplicacion->descuento_aplicado))]);
            }
            $montoTotal = $lockedPago->monto_total;

            $efectivo = $lockedPago->detallePagos()->with('metodoPago')->get()
                ->contains(fn ($p) => SesionesCaja::efectivo($p->metodoPago?->nombre));
            $sesion = app(SesionesCaja::class)->datosMovimiento($efectivo);
            DevolucionPago::create([
                'id_pago' => $lockedPago->id_pago,
                'id_usuario' => $currentUser->id_usuario,
                'fecha_hora' => Carbon::now(),
                'monto' => $montoTotal,
                'motivo' => $validated['motivo'],
                'estado' => 'ANULADO',
            ] + $sesion);

            $lockedPago->update([
                'estado' => 'ANULADO',
                'observaciones' => ($lockedPago->observaciones ? $lockedPago->observaciones.' | ' : '').'ANULADO: '.$validated['motivo'],
            ]);

            AuditService::log('ANULAR_COBRO', 'CAJA', [
                'id_pago' => $lockedPago->id_pago,
                'monto' => $montoTotal,
                'motivo' => $validated['motivo'],
            ], $lockedPago);

            return redirect()->route('caja.index')->with('success', "El Pago #{$lockedPago->id_pago} ha sido anulado correctamente.");
        });
    }

    /**
     * Listado de cuentas y deudas de propietarios.
     */
    public function cargos(Request $request): View
    {
        $propietarios = Propietario::with('persona')->orderBy('id_persona')->get();
        $aplicarPropietario = fn ($q) => $q->whereHas('cuenta', fn ($cuenta) => $cuenta->where('id_propietario', $request->integer('id_propietario')));
        $cargos = Cargo::with(['cuenta.propietario.persona', 'aplicacionesPago.pago'])
            ->when($request->filled('id_propietario'), $aplicarPropietario)
            ->orderByDesc('id_cargo')->paginate(15)->withQueryString();
        $anticipos = Pago::where('es_anticipo', true)->where('estado', 'COMPLETADO')
            ->with('cuenta.propietario.persona')->when($request->filled('id_propietario'), $aplicarPropietario)
            ->orderByDesc('id_pago')->paginate(10, ['*'], 'anticipos_pagina')->withQueryString();

        return view('caja.cargos', compact('propietarios', 'cargos', 'anticipos'));
    }

    public function guardarCargo(Request $request, ?Cargo $cargo = null): RedirectResponse
    {
        abort_unless($request->user()->canAccessModule('caja', 'write'), 403);
        $datos = $request->validate([
            'id_propietario' => [$cargo?->exists ? 'nullable' : 'required', 'integer', 'exists:propietarios,id_persona'],
            'concepto' => ['required', 'string', 'max:255'],
            'monto' => ['required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
            'descuento' => ['nullable', 'numeric', 'min:0', 'decimal:0,2', 'lte:monto'],
        ]);
        app(ControlCaja::class)->ejecutar(function () use ($datos, $cargo, $request) {
            $actual = $cargo?->exists ? Cargo::whereKey($cargo->getKey())->lockForUpdate()->firstOrFail() : new Cargo;
            if (Moneda::centavos($datos['descuento'] ?? $actual->descuento ?? 0) !== Moneda::centavos($actual->descuento ?? 0)) {
                abort_unless(DescuentoManual::puedeAutorizar($request->user()), 403);
            }
            if ($actual->exists && ($actual->estado === 'ANULADO' || $actual->aplicacionesPago()
                ->whereHas('pago', fn ($q) => $q->where('estado', '!=', 'ANULADO')->orWhereNull('estado'))->exists())) {
                throw ValidationException::withMessages(['concepto' => 'Este cargo ya tiene pagos aplicados o está anulado.']);
            }
            if (! $actual->exists) {
                $cuenta = Cuenta::firstOrCreate(['id_propietario' => $datos['id_propietario']], ['fecha_apertura' => now()->toDateString(), 'estado' => 'ACTIVA']);
                $actual->fill(['id_cuenta' => $cuenta->getKey(), 'fecha_hora' => now(), 'estado' => 'PENDIENTE']);
            }
            if (($datos['descuento'] ?? $actual->descuento ?? 0) > $datos['monto']) {
                throw ValidationException::withMessages(['monto' => 'El monto no puede quedar por debajo del descuento autorizado.']);
            }
            $actual->fill([
                'concepto' => $datos['concepto'],
                'monto' => $datos['monto'],
                'descuento' => $datos['descuento'] ?? $actual->descuento ?? 0,
            ])->save();
            AuditService::log('GUARDAR_CARGO', 'CAJA', ['saldo_centavos' => $actual->saldoCentavos()], $actual);
        });

        return redirect()->route('caja.cargos')->with('success', 'Cargo guardado y saldo actualizado.');
    }

    public function registrarGratuidad(Request $request, Atencion $atencion): RedirectResponse
    {
        abort_unless($request->user()->hasRole(['SUPER_ADMIN', 'ADMIN']) && $request->user()->canAccessModule('caja', 'write'), 403);
        $datos = $request->validate(['motivo' => ['required', 'string', 'max:255']]);
        app(ControlCaja::class)->ejecutar(function () use ($atencion, $datos) {
            $actual = Atencion::whereKey($atencion->getKey())->lockForUpdate()->firstOrFail();
            if (! in_array($actual->estado, ['FINALIZADA', 'COMPLETADA'], true) || $actual->motivo_gratuidad
                || $actual->pagoAtencions()->whereHas('pago', fn ($q) => $q->where('estado', '!=', 'ANULADO')->orWhereNull('estado'))->exists()
                || PagoPayPal::where('id_atencion', $actual->getKey())->whereIn('estado', ['CREADO', 'PENDIENTE', 'REVISION'])->exists()) {
                throw ValidationException::withMessages(['motivo' => 'Seleccione una atención finalizada sin cobros ni operaciones PayPal pendientes.']);
            }
            $anterior = $actual->total_final;
            $actual->update(['total_final' => 0, 'motivo_gratuidad' => $datos['motivo']]);
            AuditService::log('AUTORIZAR_GRATUIDAD', 'CAJA', ['total_anterior' => $anterior, 'motivo' => $datos['motivo']], $actual);
        });

        return redirect()->route('caja.cobro', ['id_atencion' => $atencion->getKey()])->with('success', 'Atención gratuita registrada con saldo cero.');
    }

    public function aplicarAnticipo(Request $request, Pago $pago): RedirectResponse
    {
        abort_unless($request->user()->canAccessModule('caja', 'write'), 403);
        $datos = $request->validate([
            'id_atencion' => ['required_without:id_cargo', 'nullable', 'integer', 'exists:atenciones,id_atencion', 'prohibits:id_cargo'],
            'id_cargo' => ['required_without:id_atencion', 'nullable', 'integer', 'exists:cargos,id_cargo'],
            'clave_aplicacion' => ['required', 'uuid'],
            'monto' => ['required', 'numeric', 'min:0.01', 'max:99999999.99', 'decimal:0,2'],
        ]);
        app(ControlCaja::class)->ejecutar(function () use ($datos, $pago) {
            $actual = Pago::whereKey($pago->getKey())->lockForUpdate()->firstOrFail();
            $monto = Moneda::centavos($datos['monto']);
            $tabla = DB::table('operaciones_anticipo');
            $huella = hash('sha256', json_encode([$actual->getKey(), $datos['id_atencion'] ?? null, $datos['id_cargo'] ?? null, $monto]));
            $previa = $tabla->where('clave', $datos['clave_aplicacion'])->value('huella');
            if ($previa) {
                if (! hash_equals($previa, $huella)) {
                    throw ValidationException::withMessages(['monto' => 'Esta aplicación ya fue enviada con otros datos.']);
                }

                return;
            }
            $atencion = isset($datos['id_atencion']) ? Atencion::whereKey($datos['id_atencion'])->lockForUpdate()->firstOrFail() : null;
            $cargo = isset($datos['id_cargo']) ? Cargo::whereKey($datos['id_cargo'])->lockForUpdate()->firstOrFail() : null;
            $pertenece = $atencion
                ? ((int) $atencion->paciente?->id_propietario === (int) $actual->cuenta?->id_propietario && $atencion->paciente?->id_propietario)
                : ((int) $cargo->id_cuenta === (int) $actual->id_cuenta && $cargo->estado !== 'ANULADO');
            $saldo = $atencion ? Moneda::centavos($atencion->saldo_pendiente) : $cargo->saldoCentavos();
            if (! $pertenece || $monto > $saldo || $monto > $actual->anticipoDisponibleCentavos()) {
                throw ValidationException::withMessages(['monto' => 'Verifique el propietario, el saldo del cargo y el importe disponible del anticipo.']);
            }
            if ($atencion) {
                $actual->pagoAtencions()->create(['id_atencion' => $atencion->getKey(), 'monto_aplicado' => $datos['monto'], 'descuento_aplicado' => 0]);
            } else {
                $actual->aplicaciones()->create(['id_cargo' => $cargo->getKey(), 'monto_aplicado' => $datos['monto']]);
            }
            $tabla->insert(['clave' => $datos['clave_aplicacion'], 'huella' => $huella]);
            AuditService::log('APLICAR_ANTICIPO', 'CAJA', $datos, $actual);
        });

        return back()->with('success', 'Anticipo aplicado al saldo. El ingreso se conserva en el recibo original.');
    }

    public function deudas(Request $request): View
    {
        /** @var Usuario $currentUser */
        $currentUser = Auth::user();
        if (! $currentUser->canAccessModule('caja')) {
            abort(403, 'No tienes permisos para acceder al módulo de caja.');
        }

        $cuentas = Cuenta::with(['propietario.persona', 'cargos.aplicacionesPago.pago'])
            ->paginate(15);

        return view('caja.deudas', compact('cuentas'));
    }
}
