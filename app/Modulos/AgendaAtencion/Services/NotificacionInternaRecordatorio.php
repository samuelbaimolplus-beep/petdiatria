<?php

namespace App\Modulos\AgendaAtencion\Services;

use App\Mail\RecordatorioMailable;
use App\Modulos\AdministracionSeguridad\Models\Configuracion;
use App\Modulos\AgendaAtencion\Models\Recordatorio;
use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;

class NotificacionInternaRecordatorio
{
    public function enviar(Recordatorio $recordatorio): bool
    {
        $recordatorio->loadMissing(['paciente.propietario.persona', 'servicio', 'profesional.persona', 'cita.profesional.persona']);
        $email = $recordatorio->profesional_responsable?->persona?->email;
        if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            $email = Configuracion::get('clinica_email', config('mail.from.address'));
        }
        if (! $email || ! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        try {
            $enviado = Mail::to($email)->send(new RecordatorioMailable($recordatorio));
            if ($enviado === null) {
                return false;
            }
            $recordatorio->update(['estado' => 'CORREO_INTERNO', 'fecha_hora_envio' => now()]);
            return true;
        } catch (\Throwable $e) {
            Log::error('Error al enviar recordatorio interno #'.$recordatorio->id_recordatorio.': '.$e->getMessage());
            return false;
        }
    }
}
