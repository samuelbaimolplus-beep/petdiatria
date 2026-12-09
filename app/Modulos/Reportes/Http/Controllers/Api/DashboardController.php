<?php

namespace App\Modulos\Reportes\Http\Controllers\Api;

use App\Http\Controllers\Controller;
use App\Modulos\AdministracionSeguridad\Models\Cargo;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Models\Recordatorio;
use App\Modulos\CajaPagos\Models\DetallePago;
use App\Modulos\InventarioProductos\Models\Lote;
use App\Modulos\InventarioProductos\Models\Producto;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class DashboardController extends Controller
{
    public function __invoke(Request $request): JsonResponse
    {
        $usuario = $request->user();
        $agendaPropia = $usuario->hasRole(['VETERINARIO', 'SPA']);
        $hoy = now()->startOfDay();
        $mesInicio = now()->startOfMonth();

        // Citas programadas para hoy, agrupadas por hora para la gráfica de carga.
        $citasHoy = $usuario->canAccessModule('citas') ? Cita::query()
            ->when($agendaPropia, fn ($q) => $q->where('id_profesional', $usuario->id_persona))
            ->whereBetween('fecha_hora_inicio', [$hoy, $hoy->copy()->endOfDay()])
            ->orderBy('fecha_hora_inicio')
            ->get(['id_cita', 'fecha_hora_inicio', 'estado']) : collect();

        // Sala de espera: atenciones en curso/pendientes del día.
        $salaEspera = $usuario->canAccessModule('atenciones') ? Atencion::query()
            ->when($agendaPropia, fn ($q) => $q->where(fn ($asignadas) => $asignadas
                ->whereHas('profesionales', fn ($p) => $p->where('profesionales.id_persona', $usuario->id_persona))
                ->orWhereHas('cita', fn ($cita) => $cita->where('id_profesional', $usuario->id_persona))))
            ->whereBetween('fecha_hora_inicio', [$hoy, $hoy->copy()->endOfDay()])
            ->whereIn('estado', array_merge(Atencion::ESTADOS_EN_CURSO, ['PENDIENTE', 'EN_ESPERA']))
            ->count() : 0;

        // Ingresos del mes: suma de pagos aplicados (detalle_pagos).
        $ingresosMes = $usuario->canAccessModule('caja') ? (float) DetallePago::query()
            ->whereHas('pago', function ($q) use ($mesInicio) {
                $q->where('fecha_hora', '>=', $mesInicio)->where('estado', '!=', 'ANULADO');
            })
            ->sum('monto') : null;

        // Deudas vencidas: cargos pendientes sobre cuentas activas.
        $deudasVencidas = $usuario->canAccessModule('caja') ? Cargo::query()
            ->whereIn('estado', ['PENDIENTE', 'VENCIDO'])
            ->count() : null;

        // Alertas de inventario.
        $stockBajo = $usuario->canAccessModule('inventario') ? Producto::query()
            ->where('estado', 'ACTIVO')
            ->whereRaw('stock_actual IS NOT NULL AND stock_minimo IS NOT NULL AND stock_actual <= stock_minimo')
            ->count() : null;
        $vencimientos = $usuario->canAccessModule('inventario') ? Lote::query()
            ->where('estado', 'ACTIVO')
            ->whereBetween('fecha_vencimiento', [now(), now()->addDays(30)])
            ->count() : null;

        // Próximos recordatorios (7 días).
        $recordatorios = $usuario->canAccessModule('recordatorios') ? Recordatorio::query()
            ->whereIn('estado', ['PENDIENTE', 'PROGRAMADO'])
            ->whereBetween('fecha_hora_programada', [now(), now()->addDays(7)])
            ->orderBy('fecha_hora_programada')
            ->limit(5)
            ->with(['paciente.persona'])
            ->get() : collect();

        // Gráfica: carga por hora 8a-7p.
        $horas = collect(range(8, 19))->map(function (int $hora) use ($citasHoy) {
            $borde = $hora === 19;

            return [
                'hora' => $hora,
                'completadas' => $citasHoy->filter(fn ($c) => $c->fecha_hora_inicio->hour === $hora && $c->estado === 'COMPLETADA')->count(),
                'restantes' => $citasHoy->filter(fn ($c) => $c->fecha_hora_inicio->hour === $hora && $c->estado !== 'COMPLETADA')->count(),
                'borde' => $borde,
            ];
        })->values();

        $completadas = $horas->sum('completadas');
        $restantes = $horas->sum('restantes');
        $horaPico = $horas->sortByDesc(fn ($h) => $h['completadas'] + $h['restantes'])->first();

        return response()->json([
            'citas_hoy' => [
                'total' => $citasHoy->count(),
                'completadas' => $completadas,
                'restantes' => $restantes,
                'por_hora' => $horas,
                'hora_pico' => $horaPico ? [
                    'hora' => $horaPico['hora'],
                    'citas' => $horaPico['completadas'] + $horaPico['restantes'],
                ] : null,
            ],
            'sala_espera' => $salaEspera,
            'ingresos_mes' => $ingresosMes,
            'deudas_vencidas' => $deudasVencidas,
            'alertas_inventario' => [
                'stock_bajo' => $stockBajo,
                'vencimientos' => $vencimientos,
            ],
            'recordatorios' => $recordatorios->map(fn ($r) => [
                'id' => $r->id_recordatorio,
                'tipo' => $r->tipo,
                'fecha_hora_programada' => $r->fecha_hora_programada->format('Y-m-d H:i:s'),
                'paciente' => $r->paciente?->nombre,
                'propietario' => $r->paciente?->persona?->nombre,
            ]),
        ]);
    }
}
