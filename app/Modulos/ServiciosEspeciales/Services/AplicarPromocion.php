<?php

namespace App\Modulos\ServiciosEspeciales\Services;

use App\Modulos\CajaPagos\Services\Moneda;
use App\Modulos\ClientesMascotas\Models\Especie;
use App\Modulos\ServiciosEspeciales\Models\Paquete;
use Carbon\Carbon;
use Illuminate\Validation\ValidationException;

class AplicarPromocion
{
    public function detalle(int $id, ?int $especie, string $fecha, bool $estetica): array
    {
        $paquete = Paquete::whereKey($id)->lockForUpdate()->firstOrFail();
        $dia = Carbon::parse($fecha)->startOfDay();
        if (! $paquete->es_promocion || $paquete->estado !== 'ACTIVO'
            || $paquete->vigente_desde?->gt($dia) || $paquete->vigente_hasta?->lt($dia)
            || ($paquete->id_especie_promocion && (int) $paquete->id_especie_promocion !== $especie)) {
            throw ValidationException::withMessages(['id_promocion' => 'La promoción no está vigente o no corresponde a esta mascota.']);
        }

        $detalles = $paquete->detallePaquetes()->with('servicio.tarifasEspecie')->orderBy('id_servicio')->get();
        if ($detalles->isEmpty() || $detalles->contains(fn ($d) => $d->servicio?->estado !== 'ACTIVO')) {
            throw ValidationException::withMessages(['id_promocion' => 'La promoción contiene servicios que ya no están disponibles.']);
        }

        if ($estetica && $detalles->contains(fn ($d) => $d->servicio->categoria !== 'ESTETICA')) {
            throw ValidationException::withMessages(['id_promocion' => 'Para una atención estética, seleccione un combo de servicios estéticos.']);
        }

        $especieModel = Especie::find($especie);
        foreach ($detalles as $detalle) {
            $detalle->servicio->validarEspecie($especieModel, 'id_promocion');
        }

        $filas = $detalles->map(fn ($d) => [
            'id_servicio' => $d->id_servicio,
            'cantidad' => $d->cantidad_incluida,
            'precio_unitario' => $d->servicio->precioParaEspecie($especie),
        ])->all();
        $bruto = array_sum(array_map(fn ($fila) => Moneda::centavos($fila['precio_unitario']) * $fila['cantidad'], $filas));
        $total = $paquete->totalPromocionCentavos();
        if ($total > $bruto) {
            throw ValidationException::withMessages(['id_promocion' => 'El precio promocional supera el precio normal para esta mascota. Revise la promoción.']);
        }

        $descuento = $bruto - $total;
        foreach ($filas as &$fila) {
            $aplicar = min($descuento, Moneda::centavos($fila['precio_unitario']) * $fila['cantidad']);
            $fila['descuento'] = Moneda::decimal($aplicar);
            $descuento -= $aplicar;
        }

        return [$filas, Moneda::decimal($total)];
    }
}
