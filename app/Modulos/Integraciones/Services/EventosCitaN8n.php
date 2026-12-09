<?php

namespace App\Modulos\Integraciones\Services;

use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\Integraciones\Models\SolicitudCitaN8n;
use App\Modulos\Integraciones\Models\VerificacionN8n;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class EventosCitaN8n
{
    public function preferencia(int $propietario, string $canal, bool $activo, string $token): void
    {
        abort_unless(preg_match('/\Atelegram:[1-9][0-9]{0,15}\z/', $canal), 409, 'Los avisos de citas requieren Telegram.');
        $canalAutorizado = config('services.n8n.eventos_cita_canal');
        $propietarioAutorizado = config('services.n8n.eventos_cita_propietario');
        abort_if($activo && (! config('services.n8n.eventos_cita_activos') || ($canalAutorizado && $canal !== $canalAutorizado)
            || ($propietarioAutorizado && $propietario !== (int) $propietarioAutorizado)),
            409, 'Los avisos de citas aún no están habilitados para este chat.');
        if (! config('services.n8n.eventos_cita_activos')) {
            return;
        }

        DB::transaction(function () use ($propietario, $canal, $activo, $token): void {
            $verificacion = VerificacionN8n::where('canal_id', $canal)->where('id_propietario', $propietario)
                ->where('sesion_hash', hash('sha256', $token))->where('sesion_expira_en', '>', now())
                ->lockForUpdate()->first();
            abort_unless($verificacion, 401, 'Se requiere una sesión válida del propietario.');
            $canales = DB::table('n8n_canales_eventos_cita');
            $actual = (clone $canales)->where('canal_id', $canal)->lockForUpdate()->first();
            if ($activo && (int) $actual?->id_propietario !== $propietario) {
                $canales->upsert([[
                    'canal_id' => $canal, 'id_propietario' => $propietario, 'vinculo' => (string) Str::uuid(),
                    'created_at' => now(), 'updated_at' => now(),
                ]], ['canal_id'], ['id_propietario', 'vinculo', 'updated_at']);
            } elseif (! $activo) {
                $canales->where('canal_id', $canal)->where('id_propietario', $propietario)->delete();
            }
        }, 3);
    }

    public function invalidarVinculoAnterior(int $propietario, string $canal): void
    {
        if (config('services.n8n.eventos_cita_activos') && str_starts_with($canal, 'telegram:')) {
            DB::table('n8n_canales_eventos_cita')->where('canal_id', $canal)->where('id_propietario', '!=', $propietario)->delete();
        }
    }

    public function solicitud(SolicitudCitaN8n $solicitud, string $tipo): bool
    {
        if (! config('services.n8n.eventos_cita_activos')) {
            return false;
        }

        $fecha = $solicitud->inicio->copy()->setTimezone(FechaAgendaN8n::ZONA)->format('d/m/Y g:i A');
        $persona = $solicitud->profesional?->persona;
        $duracion = null;
        try {
            $duracion = app(\App\Modulos\AgendaAtencion\Services\DuracionCita::class)
                ->calcular($solicitud->id_paciente, [$solicitud->id_servicio], usarDeclarados: true)[$solicitud->id_servicio];
        } catch (\Illuminate\Validation\ValidationException) {
            // Una solicitud histórica puede carecer de las reglas actuales de duración.
        }
        if ($duracion) {
            $fin = $solicitud->inicio->copy()->addMinutes($duracion);
            $fecha .= ' – '.$fin->format($solicitud->inicio->isSameDay($fin) ? 'g:i A' : 'd/m/Y g:i A');
        }
        $motivo = match ($tipo) {
            'RECIBIDA' => 'Recibimos tu solicitud. Está pendiente de revisión y el horario aún no está reservado.',
            'RECHAZADA' => 'Recepción rechazó tu solicitud. Puedes solicitar una cita nueva desde /menu.',
            'OTRO_HORARIO' => 'Recepción necesita que elijas otro horario. Entra en /menu y selecciona Horarios y citas.',
            'CANCELADA' => 'Tu solicitud de cita fue cancelada.',
        };
        return $this->registrar($solicitud->id_propietario, "solicitud:{$solicitud->getKey()}:{$tipo}", $tipo,
            $motivo."\n".($solicitud->mascota?->nombre ?? 'Mascota').' · '.($solicitud->servicio?->nombre ?? 'Cita').' · '.$fecha."\n".'Profesional: '.(trim($persona?->nombre.' '.$persona?->apellido1) ?: 'Por asignar'));
    }

    public function cita(Cita $cita, string $tipo, ?int $solicitud = null): void
    {
        if (! config('services.n8n.eventos_cita_activos') || ! $cita->paciente) {
            return;
        }

        $inicio = $cita->fecha_hora_inicio?->copy()->setTimezone(FechaAgendaN8n::ZONA);
        $fin = $cita->fecha_hora_fin?->copy()->setTimezone(FechaAgendaN8n::ZONA);
        $fecha = $inicio?->format('d/m/Y g:i A');
        if ($inicio && $fin) {
            $fecha .= ' – '.$fin->format($inicio->isSameDay($fin) ? 'g:i A' : 'd/m/Y g:i A');
        }
        $mensaje = match ($tipo) {
            'CONFIRMADA' => 'Recepción confirmó tu cita.',
            'REPROGRAMADA' => 'Tu cita fue reprogramada.',
            'CANCELADA' => 'Tu cita fue cancelada.',
        };
        $servicios = $cita->servicios()->pluck('servicios.nombre')->implode(', ');
        $persona = $cita->profesional?->persona;
        $referencia = $solicitud ? "solicitud:{$solicitud}:{$tipo}" : "cita:{$cita->getKey()}:".Str::uuid();
        $this->registrar($cita->paciente->id_propietario, $referencia, $tipo,
            $mensaje."\n".$cita->paciente->nombre.($servicios ? ' · '.$servicios : '').($fecha ? ' · '.$fecha : '')
                ."\n".'Profesional: '.(trim($persona?->nombre.' '.$persona?->apellido1) ?: 'Por asignar'));
    }

    private function registrar(int $propietario, string $referencia, string $tipo, string $texto): bool
    {
        $propietarioAutorizado = config('services.n8n.eventos_cita_propietario');
        if ($propietarioAutorizado && $propietario !== (int) $propietarioAutorizado) {
            return false;
        }

        $vinculo = DB::table('n8n_canales_eventos_cita')->where('id_propietario', $propietario)
            ->when(config('services.n8n.eventos_cita_canal'), fn ($query, $canal) => $query->where('canal_id', $canal))
            ->orderByDesc('updated_at')->orderBy('canal_id')->value('vinculo');
        if (! $vinculo) {
            return false;
        }

        DB::table('n8n_entregas_eventos_cita')->insertOrIgnore([
            'referencia' => $referencia, 'tipo' => $tipo, 'vinculo' => $vinculo, 'texto' => $texto,
            'disponible_en' => now(), 'created_at' => now(), 'updated_at' => now(),
        ]);

        return true;
    }

    public function reclamar(): array
    {
        if (! config('services.n8n.eventos_cita_activos')) {
            return [];
        }

        $tabla = 'n8n_entregas_eventos_cita';
        $autorizadas = DB::table($tabla)->join('n8n_canales_eventos_cita as canal', 'canal.vinculo', '=', "$tabla.vinculo")
            ->when(config('services.n8n.eventos_cita_canal'), fn ($query, $canal) => $query->where('canal.canal_id', $canal))
            ->when(config('services.n8n.eventos_cita_propietario'), fn ($query, $id) => $query->where('canal.id_propietario', $id));

        return app(EntregasTelegramN8n::class)->reclamar($tabla, 'id_entrega', $autorizadas);
    }

    public function resultado(int $id, string $reclamo, string $resultado, int $espera): void
    {
        app(EntregasTelegramN8n::class)->resultado('n8n_entregas_eventos_cita', 'id_entrega', $id, $reclamo, $resultado, $espera);
    }
}
