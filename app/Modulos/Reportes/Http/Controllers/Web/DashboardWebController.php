<?php

namespace App\Modulos\Reportes\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\PermisosSistema;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Models\Recordatorio;
use App\Modulos\CajaPagos\Models\DetallePago;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\InventarioProductos\Models\Lote;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Support\ClinicNavigation;
use Illuminate\Http\Request;
use Illuminate\Http\RedirectResponse;
use Illuminate\View\View;

class DashboardWebController extends Controller
{
    public function index(Request $request): View|RedirectResponse
    {
        $user = $request->user();
        if ($user->esCliente()) {
            return redirect()->route('portal.index');
        }
        $hoy = today()->toDateString();
        $propias = $user->hasRole(['VETERINARIO', 'SPA', 'ESTETICO']);
        $indicadores = [];
        $atenciones = [];
        $citas = collect();
        $ultimosClientes = collect();
        $totalClientes = 0;

        if ($user->canAccessModule('citas')) {
            $agenda = Cita::whereDate('fecha_hora_inicio', $hoy)
                ->when($propias, fn ($q) => $q->where('id_profesional', $user->id_persona));
            $filtro = ['fecha' => $hoy, 'profesional' => $propias ? $user->id_persona : null];
            $programadas = (clone $agenda)->whereIn('estado', Cita::ESTADOS_PROGRAMADOS);
            $indicadores[] = ['Citas programadas hoy', (clone $programadas)->count(), route('citas.index', $filtro + ['estado' => 'AGENDA_ACTIVA']), 'calendar'];
            $indicadores[] = ['Citas canceladas hoy', (clone $agenda)->where('estado', 'CANCELADA')->count(), route('citas.index', $filtro + ['estado' => 'CANCELADA']), 'calendar-x'];
            $citas = $programadas->with('paciente')->orderBy('fecha_hora_inicio')->limit(5)->get();
        }

        if ($user->canAccessModule('atenciones')) {
            $base = Atencion::query()->when($propias, fn ($q) => $q->asignadasA($user->id_persona));
            $filtro = $propias ? ['asignadas' => 1] : [];
            $grupos = [
                ['Pacientes en espera', (clone $base)->whereIn('estado', Atencion::ESTADOS_EN_ESPERA), ['estado' => 'PENDIENTE'], 'clock'],
                ['Atenciones en curso', (clone $base)->enCurso(), ['estado' => 'EN_CURSO'], 'activity'],
                ['Atenciones finalizadas hoy', (clone $base)->terminadas()->whereDate('fecha_hora_fin', $hoy), ['estado' => 'FINALIZADA', 'fecha_cierre' => $hoy], 'circle-check'],
            ];
            foreach ($grupos as [$titulo, $query, $params, $icono]) {
                $url = route('atenciones.index', $filtro + $params);
                $indicadores[] = [$titulo, (clone $query)->count(), $url, $icono];
                $atenciones[] = [$titulo, $query->with('paciente')->latest('fecha_hora_inicio')->limit(5)->get(), $url];
            }
        }

        if ($user->canAccessModule('usuarios')) {
            $indicadores[] = ['Usuarios activos', Usuario::where('estado', 'ACTIVO')->count(), route('usuarios.index', ['estado' => 'ACTIVO']), 'shield-check'];
        }
        if ($user->canAccessModule('clientes')) {
            $totalClientes = Propietario::count();
            $ultimosClientes = Propietario::with('persona')->latest('id_persona')->limit(5)->get();
            $indicadores[] = ['Propietarios registrados', $totalClientes, route('clientes.index'), 'users'];
            $indicadores[] = ['Mascotas registradas', Paciente::count(), route('clientes.index', ['con_mascotas' => 'si']), 'paw-print'];
        }
        if ($user->canAccessModule('inventario')) {
            $indicadores[] = ['Productos con stock bajo', Producto::conStockBajo()->whereIn('uso_catalogo', ['MEDICO', 'AMBOS'])->count(), route('inventario.index', ['stock_bajo' => 1]), 'package'];
            $lotes = Lote::conAlertaVencimiento(today())
                ->whereHas('producto', fn ($q) => $q->whereIn('uso_catalogo', ['MEDICO', 'AMBOS']))->count();
            $indicadores[] = ['Lotes vencidos o por vencer', $lotes, route('inventario.lotes.index', ['vencimiento' => 'ALERTA']), 'triangle-alert'];
        }
        if ($user->canAccessModule('recordatorios')) {
            $pendientes = Recordatorio::whereIn('estado', ['PENDIENTE', 'PROGRAMADO', 'CORREO_INTERNO'])
                ->when($propias, fn ($q) => $q->where('id_profesional', $user->id_persona))->count();
            $indicadores[] = ['Recordatorios pendientes', $pendientes, route('recordatorios.index', ['asignados' => $propias ? 1 : null]), 'bell-ring'];
        }

        if ($user->canAccessModule('caja')) {
            $ingresos = DetallePago::whereHas('pago', fn ($q) => $q->whereBetween('fecha_hora', [now()->startOfMonth(), now()->endOfMonth()])
                ->where('estado', '!=', 'ANULADO'))->sum('monto');
            $indicadores[] = ['Ingresos del mes', 'Bs. '.number_format((float) $ingresos, 2), route('caja.index'), 'receipt'];
        }

        return view('dashboard.index', [
            'shortcuts' => ClinicNavigation::shortcuts(ClinicNavigation::groups($user), $user, 4),
            'totalClientes' => $totalClientes,
            'ultimosClientes' => $ultimosClientes,
            'rol' => PermisosSistema::nombre($user->rol_principal),
            'indicadores' => $indicadores,
            'atenciones' => $atenciones,
            'citas' => $citas,
        ]);
    }
}
