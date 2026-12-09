<?php

namespace App\Modulos\AgendaAtencion\Services;

use App\Modulos\ServiciosEspeciales\Models\Vehiculo;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Carbon\Carbon;

class ConsultarDisponibilidad
{
    public function consultar(Carbon $fecha, int $minutos, ?int $profesionalId = null, array $servicios = [], ?Vehiculo $unidad = null, ?int $excluirCita = null, ?int $pacienteId = null): array
    {
        $agenda = app(AgendaCitas::class);
        $fecha = $fecha->copy()->setTimezone(AgendaCitas::ZONA)->startOfDay();
        $ahora = Carbon::now(AgendaCitas::ZONA);
        $ocupacionesUnidad = $unidad
            ? $agenda->ocupacionesUnidad($unidad->getKey(), $fecha->copy()->startOfDay(), $fecha->copy()->addDays(2)->startOfDay())->get(['fecha_hora_inicio', 'fecha_hora_fin'])
            : collect();
        $ocupacionesPaciente = $pacienteId
            ? $agenda->ocupacionesPaciente($pacienteId, $fecha, $fecha->copy()->addDays(2), $excluirCita)->get(['fecha_hora_inicio', 'fecha_hora_fin'])
            : collect();
        $query = Profesional::where('estado', 'ACTIVO')->with([
            'persona', 'servicios', 'horarios',
            'citas' => fn ($q) => $q->where('fecha_hora_inicio', '<', $fecha->copy()->addDays(2)->startOfDay())->where('fecha_hora_fin', '>', $fecha->copy()->startOfDay()),
            'bloqueosAgenda' => fn ($q) => $q->where('fecha_hora_inicio', '<', $fecha->copy()->addDays(2)->startOfDay())->where('fecha_hora_fin', '>', $fecha->copy()->subDay()->startOfDay()),
        ])->when($profesionalId, fn ($q) => $q->whereKey($profesionalId));
        foreach (array_unique($servicios) as $id) {
            $query->whereHas('servicios', fn ($q) => $q->where('servicios.id_servicio', $id)->where('servicios.estado', 'ACTIVO'));
        }
        $resultado = [];
        foreach ($query->get() as $prof) {
            $slots = [];
            foreach ([$fecha->copy()->subDay(), $fecha->copy()] as $dia) {
                foreach ($prof->horarios->where('dia_semana', $dia->dayOfWeekIso)->filter(fn ($h) => in_array(strtoupper((string) ($h->estado ?? 'ACTIVO')), ['ACTIVO', '1', 'TRUE'], true)) as $turno) {
                    $inicio = Carbon::parse($dia->toDateString().' '.$turno->hora_inicio, AgendaCitas::ZONA);
                    $fin = Carbon::parse($dia->toDateString().' '.$turno->hora_fin, AgendaCitas::ZONA);
                    if ($fin->lessThanOrEqualTo($inicio)) {
                        $fin->addDay();
                    }
                    while ($inicio->copy()->addMinutes($minutos)->lessThanOrEqualTo($fin)) {
                        $hasta = $inicio->copy()->addMinutes($minutos);
                        if ($inicio->isSameDay($fecha) && $agenda->motivoHorarioNoReservable($inicio, $ahora) === null
                            && $agenda->disponible($prof, $inicio, $hasta, $excluirCita)
                            && ! $ocupacionesPaciente->contains(fn ($cita) => $cita->fecha_hora_inicio < $hasta && $cita->fecha_hora_fin > $inicio)
                            && ! $ocupacionesUnidad->contains(fn ($cita) => $cita->fecha_hora_inicio < $hasta && $cita->fecha_hora_fin > $inicio)) {
                            $slots[$inicio->toDateTimeString()] = [
                                'inicio' => $inicio->toDateTimeString(), 'fin' => $hasta->toDateTimeString(),
                                'hora' => $inicio->format('H:i'), 'hora_fin' => $hasta->format('H:i'),
                                'texto' => $inicio->format('H:i').' - '.$hasta->format('H:i'),
                                'texto_visible' => $inicio->format('g:i A').' – '.$hasta->format($inicio->isSameDay($hasta) ? 'g:i A' : 'd/m g:i A'),
                            ];
                        }
                        $inicio->addMinutes(15);
                    }
                }
            }
            ksort($slots);
            $resultado[] = ['id_profesional' => $prof->id_persona, 'nombre' => trim($prof->persona?->nombre.' '.$prof->persona?->apellido1), 'slots' => array_values($slots), 'tiene_horarios' => $prof->horarios->filter(fn ($h) => in_array(strtoupper((string) ($h->estado ?? 'ACTIVO')), ['ACTIVO', '1', 'TRUE'], true))->isNotEmpty()];
        }

        return $resultado;
    }
}
