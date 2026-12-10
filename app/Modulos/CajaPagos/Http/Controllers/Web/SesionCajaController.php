<?php

namespace App\Modulos\CajaPagos\Http\Controllers\Web;

use App\Modulos\CajaPagos\Models\CierreCaja;
use App\Modulos\CajaPagos\Models\EgresoCaja;
use App\Modulos\CajaPagos\Models\Pago;
use App\Modulos\CajaPagos\Services\CierrePeriodo;
use App\Modulos\CajaPagos\Services\SesionesCaja;
use Illuminate\Http\RedirectResponse;
use Illuminate\Http\Request;
use Illuminate\View\View;

class SesionCajaController
{
    public function index(Request $request, SesionesCaja $servicio): View
    {
        abort_unless(SesionesCaja::disponible(), 404);
        $sesion = $servicio->actual();
        $puedeCerrar = app(CierrePeriodo::class)->puedeCerrar($request->user());
        $resumen = $sesion && $puedeCerrar ? $servicio->resumen($sesion) : null;
        $puedeAbrir = $servicio->puedeAbrir($request->user());
        $conteo = $sesion && $puedeCerrar ? $servicio->ultimoConteo($sesion) : null;
        $historial = $puedeCerrar ? CierreCaja::with('sesion.responsable.persona')->latest('id_cierre')->paginate(12) : null;
        $pendientes = $puedeCerrar ?
            Pago::whereNull('id_cierre')->whereNull('id_sesion_caja')->where('estado', '!=', 'ANULADO')->count()
            + EgresoCaja::whereNull('id_cierre')->whereNull('id_sesion_caja')->count() : null;

        return view('caja.sesion', compact('sesion', 'puedeCerrar', 'puedeAbrir', 'resumen', 'historial', 'pendientes', 'conteo'));
    }

    public function abrir(Request $request, SesionesCaja $servicio): RedirectResponse
    {
        $servicio->abrir($request->user(), $request->validate([
            'monto_inicial' => ['required', 'decimal:0,2', 'min:0', 'max:999999999.99'],
            'observaciones' => ['nullable', 'string', 'max:500'],
        ]));

        return redirect()->route('caja.sesion')->with('success', 'Caja abierta.');
    }

    public function cerrar(Request $request, SesionesCaja $servicio, int $id): RedirectResponse
    {
        abort_unless(SesionesCaja::disponible(), 404);
        $cierre = $servicio->cerrar($request->user(), $id, $request->validate([
            'efectivo_contado' => ['required', 'decimal:0,2', 'min:0', 'max:999999999.99'],
            'huella' => ['required', 'string', 'size:64'],
            'observaciones' => ['nullable', 'string', 'max:500'],
            'justificacion_diferencia' => ['nullable', 'string', 'max:500'],
        ]));

        return redirect()->route('caja.cierre.show', $cierre)->with('success', 'Caja cerrada.');
    }

    public function registrarConteo(Request $request, SesionesCaja $servicio, int $id): RedirectResponse
    {
        abort_unless(SesionesCaja::disponible(), 404);
        $servicio->registrarConteo($request->user(), $id, $request->validate([
            'efectivo_contado' => ['required', 'decimal:0,2', 'min:0', 'max:999999999.99'],
            'observaciones' => ['nullable', 'string', 'max:500'],
        ]));

        return redirect()->route('caja.sesion')->with('success', 'Conteo registrado para revisión de administración.');
    }
}
