<?php

namespace App\Modulos\Integraciones\Services;

use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Models\Recordatorio;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ServiciosEspeciales\Models\Suscripcion;
use Carbon\CarbonInterface;
use Illuminate\Support\Facades\Date;
use Illuminate\Support\Facades\DB;

class EntregarRecordatoriosN8n
{
    /**
     * @return list<array{id_entrega: int, chat_id: string, texto: string}>
     */
    public function reclamar(): array
    {
        if (! config('services.n8n.recordatorios_activos')) {
            return [];
        }

        $limite = now()->addDay();
        $canales = DB::table('n8n_canales_recordatorio')->where('activo', true)->where('canal_id', 'like', 'telegram:%')
            ->orderBy('id_canal')->cursor();
        $entregas = [];

        foreach ($canales as $canal) {
            foreach ($this->proximos($canal->id_propietario, $limite) as $evento) {
                $entrega = $this->reclamarEvento($canal, $evento);
                if ($entrega !== null) {
                    $entregas[] = $entrega;
                }

                if (count($entregas) === 10) {
                    return $entregas;
                }
            }
        }

        return $entregas;
    }

    public function resultado(int $id, bool $enviado): void
    {
        DB::table('n8n_entregas_recordatorio')->where('id_entrega', $id)->where('estado', 'RECLAMADO')
            ->update(['estado' => $enviado ? 'ENVIADO' : 'FALLO', 'updated_at' => now()]);
    }

    /**
     * @return iterable<array{tipo: string, id: int, fecha: CarbonInterface, texto: string}>
     */
    private function proximos(int $propietario, CarbonInterface $limite): iterable
    {
        $mascotas = Paciente::where('id_propietario', $propietario)->select('id_paciente');

        $citas = Cita::whereIn('id_paciente', $mascotas)->whereIn('estado', ['CONFIRMADA', 'PROGRAMADA'])
            ->whereBetween('fecha_hora_inicio', [now(), $limite])->orderBy('id_cita')->cursor();
        foreach ($citas as $cita) {
            $inicio = $cita->fecha_hora_inicio;
            $fin = $cita->fecha_hora_fin;
            $horario = $inicio->format('d/m/Y g:i A');
            if ($fin) {
                $horario .= ' – '.$fin->format($inicio->isSameDay($fin) ? 'g:i A' : 'd/m/Y g:i A');
            }
            yield ['tipo' => 'cita', 'id' => $cita->getKey(), 'fecha' => $cita->fecha_hora_inicio,
                'texto' => 'Tienes una cita programada para el '.$horario.'.'];
        }

        $recordatorios = Recordatorio::whereIn('id_paciente', $mascotas)->where('estado', 'PENDIENTE')
            ->whereNull('id_cita')->whereBetween('fecha_hora_programada', [now(), $limite])
            ->orderBy('id_recordatorio')->cursor();
        foreach ($recordatorios as $recordatorio) {
            $fecha = Date::parse($recordatorio->fecha_hora_programada);
            yield ['tipo' => 'recordatorio', 'id' => $recordatorio->getKey(), 'fecha' => $fecha,
                'texto' => 'Tienes un recordatorio de Petdiatría para el '.$fecha->format('d/m/Y g:i A').'.'];
        }

        $suscripciones = Suscripcion::whereIn('id_paciente', $mascotas)->where('estado', 'ACTIVA')
            ->whereBetween('fecha_fin', [now()->toDateString(), $limite->toDateString()])
            ->orderBy('id_suscripcion')->cursor();
        foreach ($suscripciones as $suscripcion) {
            $fecha = Date::parse($suscripcion->fecha_fin);
            yield ['tipo' => 'suscripcion', 'id' => $suscripcion->getKey(), 'fecha' => $fecha,
                'texto' => 'Tienes una suscripción que vence el '.$fecha->format('d/m/Y').'.'];
        }
    }

    /**
     * @param  array{tipo: string, id: int, fecha: CarbonInterface, texto: string}  $evento
     * @return array{id_entrega: int, chat_id: string, texto: string}|null
     */
    private function reclamarEvento(object $canal, array $evento): ?array
    {
        return DB::transaction(function () use ($canal, $evento): ?array {
            $vigente = DB::table('n8n_canales_recordatorio')->where('id_canal', $canal->id_canal)
                ->where('id_propietario', $canal->id_propietario)->where('activo', true)->lockForUpdate()->first();
            if (! $vigente) {
                return null;
            }

            $referencia = hash('sha256', implode(':', [$evento['tipo'], $evento['id'], $evento['fecha']->getTimestamp()]));
            $clave = ['id_canal' => $canal->id_canal, 'referencia' => $referencia];
            $inserto = DB::table('n8n_entregas_recordatorio')->insertOrIgnore($clave + [
                'estado' => 'RECLAMADO', 'created_at' => now(), 'updated_at' => now(),
            ]);
            if ($inserto !== 1) {
                return null;
            }

            return [
                'id_entrega' => DB::table('n8n_entregas_recordatorio')->where($clave)->value('id_entrega'),
                'chat_id' => substr($vigente->canal_id, strlen('telegram:')),
                'texto' => $evento['texto'].' Consulta los detalles desde /menu.',
            ];
        }, 3);
    }
}
