<?php

namespace App\Modulos\AgendaAtencion\Http\Controllers\Web;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Models\Recordatorio;
use App\Modulos\InventarioProductos\Models\Lote;
use App\Modulos\InventarioProductos\Models\Producto;
use Carbon\Carbon;
use Illuminate\Http\JsonResponse;
use Illuminate\Support\Facades\Auth;

class NotificacionWebController extends Controller
{
    /**
     * Devuelve las notificaciones del sistema agrupadas por tipo respetando la autorización del usuario (SEC-21).
     */
    public function index(): JsonResponse
    {
        try {
            /** @var Usuario|null $currentUser */
            $currentUser = Auth::user();
            $notificaciones = [];

            // 1. Citas del día (AGENDADA) — Requiere módulo 'citas'
            if ($currentUser && $currentUser->canAccessModule('citas')) {
                $citasHoy = Cita::with(['paciente.propietario.persona'])
                    ->whereDate('fecha_hora_inicio', Carbon::today())
                    ->whereIn('estado', ['AGENDADA', 'PROGRAMADA', 'PENDIENTE'])
                    ->orderBy('fecha_hora_inicio')
                    ->limit(5)
                    ->get()
                    ->map(function ($cita) {
                        $url = \Illuminate\Support\Facades\Route::has('citas.index')
                            ? route('citas.index')
                            : url('/citas');

                        return [
                            'id' => 'cita-'.$cita->id_cita,
                            'tipo' => 'cita',
                            'icono' => 'calendar',
                            'titulo' => 'Cita hoy: '.($cita->paciente?->nombre ?? 'Paciente'),
                            'detalle' => $cita->fecha_hora_inicio?->format('g:i A').' — '.
                                trim(($cita->paciente?->propietario?->persona?->nombre ?? '').' '.
                                    ($cita->paciente?->propietario?->persona?->apellido1 ?? '')),
                            'url' => $url,
                            'color' => 'primary',
                        ];
                    });
            } else {
                $citasHoy = collect();
            }

            // 2. Alertas de inventario — Requiere módulo 'inventario'
            if ($currentUser && $currentUser->canAccessModule('inventario')) {
                $productosConStock = Producto::where('estado', 'ACTIVO')
                    ->whereNotNull('stock_minimo')
                    ->withSum('movimientoInventarios as stock_calculado', 'cantidad')
                    ->get()
                    ->each(function ($p) {
                        $p->stock_actual = (float) ($p->stock_calculado ?? 0);
                    })
                    ->filter(function ($p) {
                        return $p->stock_actual <= $p->stock_minimo;
                    })
                    ->take(5)
                    ->map(function ($p) {
                        $url = \Illuminate\Support\Facades\Route::has('inventario.alertas')
                            ? route('inventario.alertas')
                            : (\Illuminate\Support\Facades\Route::has('inventario.index') ? route('inventario.index') : url('/inventario'));

                        return [
                            'id' => 'stock-'.$p->id_producto,
                            'tipo' => 'inventario',
                            'icono' => 'package',
                            'titulo' => 'Stock bajo: '.$p->nombre,
                            'detalle' => 'Saldo: '.$p->stock_actual.' unidades (mín. '.(float) $p->stock_minimo.').',
                            'url' => $url,
                            'color' => 'amber',
                        ];
                    });

                // 3. Lotes vencidos y por vencer dentro de los próximos 30 días.
                $hoy = Carbon::today();
                $lotesPorVencer = Lote::with('producto')
                    ->conAlertaVencimiento($hoy)
                    ->orderBy('fecha_vencimiento')
                    ->get()
                    ->map(function ($lote) use ($hoy) {
                        $vencido = $lote->clasificacionVencimiento($hoy) === 'VENCIDO';
                        $dias = (int) $hoy->diffInDays(Carbon::parse($lote->fecha_vencimiento)->startOfDay());
                        $url = \Illuminate\Support\Facades\Route::has('inventario.alertas')
                            ? route('inventario.alertas')
                            : (\Illuminate\Support\Facades\Route::has('inventario.index') ? route('inventario.index') : url('/inventario'));

                        return [
                            'id' => 'lote-'.$lote->id_lote,
                            'tipo' => 'inventario',
                            'icono' => 'alert-triangle',
                            'titulo' => ($vencido ? 'Vencido: ' : 'Próximo a vencer: ').($lote->producto?->nombre ?? 'Producto'),
                            'detalle' => ($vencido ? 'Venció el '.Carbon::parse($lote->fecha_vencimiento)->format('d/m/Y') : "Vence en {$dias} días")." — Lote #{$lote->numero_lote}",
                            'url' => $url,
                            'color' => 'rose',
                        ];
                    });
            } else {
                $productosConStock = collect();
                $lotesPorVencer = collect();
            }

            // 4. Recordatorios próximos — Requiere módulo 'recordatorios'
            if ($currentUser && $currentUser->canAccessModule('recordatorios')) {
                $recordatorios = Recordatorio::with(['paciente.propietario.persona'])
                    ->whereIn('estado', ['PENDIENTE', 'PROGRAMADO'])
                    ->whereBetween('fecha_hora_programada', [now(), now()->addDays(7)])
                    ->orderBy('fecha_hora_programada')
                    ->limit(5)
                    ->get()
                    ->map(function ($r) {
                        $fecha = Carbon::parse($r->fecha_hora_programada)->format('d/m');
                        $url = \Illuminate\Support\Facades\Route::has('recordatorios.index')
                            ? route('recordatorios.index')
                            : url('/recordatorios');

                        return [
                            'id' => 'rec-'.$r->id_recordatorio,
                            'tipo' => 'recordatorio',
                            'icono' => 'bell-ring',
                            'titulo' => ($r->tipo ?? 'Recordatorio').': '.($r->paciente?->nombre ?? 'Paciente'),
                            'detalle' => $fecha.' — '.trim(($r->paciente?->propietario?->persona?->nombre ?? '').' '.($r->paciente?->propietario?->persona?->apellido1 ?? '')),
                            'url' => $url,
                            'color' => 'violet',
                        ];
                    });
            } else {
                $recordatorios = collect();
            }

            $readIds = session()->get('notificaciones_leidas', []);

            $todas = collect()
                ->merge($citasHoy)
                ->merge($productosConStock)
                ->merge($lotesPorVencer)
                ->merge($recordatorios)
                ->map(function ($item) use ($readIds) {
                    $item['leida'] = in_array($item['id'], $readIds, true);

                    return $item;
                })
                ->values();

            $pendientes = $todas->where('leida', false)->count();

            return response()->json([
                'total' => $pendientes,
                'total_general' => $todas->count(),
                'notificaciones' => $todas,
            ]);
        } catch (\Throwable $e) {
            \Illuminate\Support\Facades\Log::error('Error al generar notificaciones web: '.$e->getMessage(), [
                'exception' => $e,
            ]);

            return response()->json([
                'total' => 0,
                'total_general' => 0,
                'notificaciones' => [],
            ]);
        }
    }

    /**
     * Marca una notificación como leída en la sesión.
     */
    public function marcarLeida(string $id): JsonResponse
    {
        $readIds = session()->get('notificaciones_leidas', []);
        if (! in_array($id, $readIds, true)) {
            $readIds[] = $id;
            session()->put('notificaciones_leidas', $readIds);
        }

        return response()->json(['success' => true]);
    }

    /**
     * Marca todas las notificaciones como leídas.
     */
    public function marcarTodas(): JsonResponse
    {
        // Traer todos los IDs actuales y marcarlos
        $readIds = session()->get('notificaciones_leidas', []);

        $citas = Cita::whereDate('fecha_hora_inicio', Carbon::today())->pluck('id_cita')->map(fn ($id) => 'cita-'.$id);
        $prods = Producto::where('estado', 'ACTIVO')->pluck('id_producto')->map(fn ($id) => 'stock-'.$id);
        $lotes = Lote::where('estado', 'ACTIVO')->pluck('id_lote')->map(fn ($id) => 'lote-'.$id);
        $recs = Recordatorio::whereIn('estado', ['PENDIENTE', 'PROGRAMADO'])->pluck('id_recordatorio')->map(fn ($id) => 'rec-'.$id);

        $allIds = $citas->merge($prods)->merge($lotes)->merge($recs)->all();
        $updated = array_unique(array_merge($readIds, $allIds));
        session()->put('notificaciones_leidas', $updated);

        return response()->json(['success' => true]);
    }
}
