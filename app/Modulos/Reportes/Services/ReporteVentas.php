<?php

namespace App\Modulos\Reportes\Services;

use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\InventarioProductos\Models\Venta;
use Carbon\CarbonInterface;
use Illuminate\Support\Collection;

class ReporteVentas
{
    public function operaciones(CarbonInterface $desde, CarbonInterface $hasta): Collection
    {
        ParametrosReporte::validarRango($desde, $hasta);
        $desde = $desde->copy()->startOfDay();
        $hasta = $hasta->copy()->startOfDay()->addDay();
        $productos = Venta::with('detalleVentas.producto')->where('estado', 'COMPLETADA')
            ->where('fecha_hora', '>=', $desde)->where('fecha_hora', '<', $hasta)->get()
            ->map(fn ($venta) => [
                'tipo' => 'Productos', 'id' => $venta->id_venta, 'fecha' => $venta->fecha_hora,
                'conceptos' => $venta->detalleVentas->map(fn ($d) => ($d->producto?->nombre ?? 'Producto #'.$d->id_producto).' × '.$d->cantidad)->implode('; '),
                'monto' => (float) $venta->total,
            ]);
        $servicios = Atencion::with('atencionServicios.servicio')->terminadas()->has('atencionServicios')
            ->where('fecha_hora_fin', '>=', $desde)->where('fecha_hora_fin', '<', $hasta)->get()
            ->map(fn ($atencion) => [
                'tipo' => 'Servicios', 'id' => $atencion->id_atencion, 'fecha' => $atencion->fecha_hora_fin,
                'conceptos' => $atencion->atencionServicios->map(fn ($d) => ($d->servicio?->nombre ?? 'Servicio #'.$d->id_servicio).' × '.$d->cantidad)->implode('; '),
                'monto' => (float) ($atencion->total_final ?? 0),
            ]);

        return $productos->concat($servicios)->sortByDesc('fecha')->values();
    }
}
