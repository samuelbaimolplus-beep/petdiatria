<?php

namespace App\Modulos\AgendaAtencion\Services;

use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\Integraciones\Services\EventosCitaN8n;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class CancelarCita
{
    public function ejecutar(Cita $cita, string $motivo): bool
    {
        return DB::transaction(function () use ($cita, $motivo) {
            $actual = Cita::whereKey($cita->getKey())->lockForUpdate()->firstOrFail();
            if ($actual->sesionContratada()) {
                throw ValidationException::withMessages(['motivo_cancelacion' => 'Las citas de suscripción no se cancelan individualmente.']);
            }
            $domicilio = $actual->servicioDomicilio()->lockForUpdate()->first();
            if ($domicilio?->id_planificacion) {
                throw ValidationException::withMessages(['estado' => 'Cancela la visita desde su itinerario de estética móvil.']);
            }
            if ($domicilio && $domicilio->estado === 'CANCELADO') {
                $cita->refresh();

                return false;
            }
            if ($domicilio && ($domicilio->estado === 'COMPLETADO' || in_array($actual->estado, ['COMPLETADA', 'ATENDIDA'], true))) {
                throw ValidationException::withMessages(['estado' => 'No se puede cancelar un servicio a domicilio finalizado.']);
            }
            $actualizada = Cita::whereKey($cita->getKey())
                ->where(fn ($query) => $query->whereNull('estado')->orWhere('estado', '!=', 'CANCELADA'))
                ->update(['estado' => 'CANCELADA', 'motivo_cancelacion' => $motivo]);

            if ($actualizada) {
                $cita->servicioDomicilio()->where(fn ($q) => $q->whereNull('estado')->orWhereIn('estado', ServicioDomicilio::ACTIVOS))->update(['estado' => 'CANCELADO']);
            }
            $cita->refresh();
            if ($actualizada) {
                app(EventosCitaN8n::class)->cita($cita, 'CANCELADA');
            }

            return $actualizada === 1;
        });
    }
}
