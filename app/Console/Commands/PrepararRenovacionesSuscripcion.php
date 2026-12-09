<?php

namespace App\Console\Commands;

use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\ServiciosEspeciales\Models\Suscripcion;
use App\Modulos\ServiciosEspeciales\Services\ProponerSuscripcion;
use Carbon\Carbon;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class PrepararRenovacionesSuscripcion extends Command
{
    protected $signature = 'suscripciones:preparar-renovaciones';

    protected $description = 'Prepara propuestas impagas para las suscripciones con renovación autorizada';

    public function handle(ProponerSuscripcion $propuestas): int
    {
        if (! ProponerSuscripcion::disponible()) {
            return self::SUCCESS;
        }

        $hoy = now(AgendaCitas::ZONA);
        $total = 0;
        Suscripcion::where('arquitectura_imp01', true)->where('renovacion_automatica', true)->whereNotNull('fecha_pago')
            ->where(fn ($q) => $q->whereDate('fecha_fin', '<=', $hoy)->orWhere('estado', 'COMPLETADA'))
            ->whereNotExists(fn ($q) => $q->from('suscripciones as nueva')
                ->whereColumn('nueva.id_suscripcion_anterior', 'suscripciones.id_suscripcion'))
            ->chunkById(100, function ($suscripciones) use ($hoy, $propuestas, &$total) {
                foreach ($suscripciones as $anterior) {
                    $primera = DB::table('sesiones_suscripcion')->where('id_suscripcion', $anterior->getKey())
                        ->orderBy('numero_sesion')->first(['fecha_programada_original']);
                    if (! $primera) {
                        continue;
                    }
                    $habitual = Carbon::parse($primera->fecha_programada_original, AgendaCitas::ZONA);
                    $fin = $anterior->fecha_finalizacion && $anterior->estado === 'COMPLETADA'
                        ? $anterior->fecha_finalizacion : $anterior->fecha_fin;
                    $inicio = Carbon::parse($fin, AgendaCitas::ZONA)->startOfDay()->addDay()
                        ->max($hoy->copy()->startOfDay()->addDay());
                    $dia = (int) ($anterior->dia_habitual ?: $habitual->dayOfWeekIso);
                    $inicio->addDays(($dia - $inicio->dayOfWeekIso + 7) % 7)
                        ->setTimeFromTimeString($anterior->hora_habitual ?: $habitual->format('H:i:s'));

                    try {
                        $propuestas->guardar([
                            'id_propietario' => $anterior->id_propietario, 'id_paciente' => $anterior->id_paciente,
                            'id_paquete' => $anterior->id_paquete,
                            'inicio' => $inicio->format('Y-m-d\TH:i'), 'precio_manual' => 0,
                            'id_suscripcion_anterior' => $anterior->getKey(),
                        ], automatica: true);
                        $total++;
                    } catch (ValidationException $e) {
                        $this->warn('Suscripción '.$anterior->getKey().': '.collect($e->errors())->flatten()->first());
                    }
                }
            }, 'id_suscripcion');
        $this->info('Propuestas preparadas: '.$total);

        return self::SUCCESS;
    }
}
