<?php

namespace App\Modulos\AgendaAtencion\Services;

use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\Recordatorio;
use App\Modulos\GestionClinica\Models\AtencionVeterinaria;
use Carbon\Carbon;

class SeguimientoClinico
{
    // Al editar, la atención se bloquea antes de llamar a este método.
    public static function sincronizar(AtencionVeterinaria $vet, Atencion $atencion): void
    {
        $recordatorio = Recordatorio::where('id_atencion_origen', $atencion->getKey())
            ->where('tipo', 'CONTROL')->orderBy('id_recordatorio')->lockForUpdate()->first();
        $fecha = $vet->fecha_reconsulta ? Carbon::parse($vet->fecha_reconsulta)->setTime(9, 0) : null;
        if ($recordatorio) {
            if (in_array($recordatorio->estado, ['PENDIENTE', 'PROGRAMADO'], true) && $vet->wasChanged('fecha_reconsulta')) {
                $recordatorio->update($fecha ? ['fecha_hora_programada' => $fecha] : ['estado' => 'CANCELADO']);
            }

            return;
        }
        if ($fecha) {
            Recordatorio::create([
                'id_atencion_origen' => $atencion->getKey(),
                'id_paciente' => $atencion->id_paciente,
                'id_profesional' => $atencion->profesional?->id_persona,
                'tipo' => 'CONTROL',
                'fecha_hora_programada' => $fecha,
                'medio_envio' => 'EMAIL',
                'mensaje' => 'Coordinar el control programado en la atención #'.$atencion->getKey().'.',
                'estado' => 'PENDIENTE',
            ]);
        }
    }
}
