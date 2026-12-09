<?php

namespace App\Modulos\AgendaAtencion\Services;

use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\Integraciones\Services\ReservarCitaN8n;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Carbon\Carbon;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;

class ProgramarVisita
{
    public function __construct(
        private AgendaCitas $agenda,
        private ConsultarDisponibilidad $disponibilidad,
        private DuracionCita $duracion,
        private ReservarCitaN8n $reservas,
    ) {}

    public function planificar(Paciente $mascota, array $ids, Carbon $inicio): array
    {
        $this->agenda->validarAnticipacion($inicio);
        $servicios = Servicio::where('estado', 'ACTIVO')->whereKey($ids)->get()->keyBy('id_servicio');
        abort_unless($servicios->count() === count($ids), 422, 'Hay servicios que ya no están activos.');
        $duraciones = $this->duracion->calcular($mascota->getKey(), $ids, usarDeclarados: true);
        $desde = $inicio->copy();
        $sesiones = [];
        $faltantes = [];
        foreach ($ids as $id) {
            $servicio = $servicios[$id];
            $minutos = $duraciones[$id];
            $fin = $desde->copy()->addMinutes($minutos);
            $profesionales = Profesional::where('estado', 'ACTIVO')
                ->whereHas('servicios', fn ($q) => $q->where('servicios.id_servicio', $id))
                ->with(['persona', 'horarios'])->orderBy('id_persona')->get();
            $profesional = $desde->isSameDay($inicio) && $this->agenda->pacienteDisponible($mascota->getKey(), $desde, $fin)
                ? $profesionales->first(fn ($p) => $this->agenda->disponible($p, $desde, $fin)) : null;
            $turno = $desde->copy();
            if (! $profesional && $desde->isSameDay($inicio)) {
                $opciones = $this->disponibilidad->consultar($inicio, $minutos, servicios: [$id]);
                $ordenadas = collect($opciones)->flatMap(fn ($p) => collect($p['slots'])->map(fn ($slot) => [
                    'inicio' => $slot['inicio'], 'profesional' => $p['id_profesional'],
                ]))->sortBy(['inicio', 'profesional']);
                foreach ($ordenadas as $opcion) {
                    $candidato = Carbon::parse($opcion['inicio'], AgendaCitas::ZONA);
                    if ($candidato->gte($desde) && $this->agenda->pacienteDisponible($mascota->getKey(), $candidato, $candidato->copy()->addMinutes($minutos))) {
                        $turno = $candidato;
                        $profesional = $profesionales->find($opcion['profesional']);
                        break;
                    }
                }
            }
            if (! $profesional) {
                $faltantes[] = $servicio->nombre;

                continue;
            }

            $fin = $turno->copy()->addMinutes($minutos);
            $sesiones[] = [
                'id_servicio' => $id, 'servicio' => $servicio->nombre, 'area' => $servicio->categoria,
                'id_profesional' => $profesional->getKey(),
                'profesional' => trim($profesional->persona?->nombre.' '.$profesional->persona?->apellido1),
                'inicio' => $turno->format('Y-m-d H:i'), 'fin' => $fin->format('Y-m-d H:i'),
                'minutos' => $minutos, 'espera' => (int) $desde->diffInMinutes($turno),
                'precio' => $servicio->precioParaEspecie($mascota->id_especie),
                'modalidad' => $servicio->modalidad_reserva_n8n,
            ];
            $desde = $fin;
        }

        return ['mascota' => $mascota->getKey(), 'clave' => (string) Str::uuid(), 'sesiones' => $sesiones, 'faltantes' => $faltantes];
    }

    public function confirmar(Paciente $mascota, array $plan): array
    {
        abort_unless($mascota->propietario, 422, 'La mascota necesita un propietario registrado.');

        return DB::transaction(function () use ($mascota, $plan): array {
            $mascota->propietario()->lockForUpdate()->firstOrFail();
            Paciente::whereKey($mascota->getKey())->lockForUpdate()->firstOrFail();
            $profesionales = array_column($plan['sesiones'], 'id_profesional');
            Profesional::whereKey($profesionales)->orderBy('id_persona')->lockForUpdate()->get(['id_persona']);

            return array_map(fn ($s) => $this->reservas->solicitar($mascota->propietario, [
                'id_paciente' => $mascota->getKey(), 'id_servicio' => $s['id_servicio'],
                'id_profesional' => $s['id_profesional'], 'inicio' => $s['inicio'],
                'duracion_esperada' => $s['minutos'], 'modalidad_esperada' => $s['modalidad'], 'precio_esperado' => $s['precio'],
                'clave' => 'visita:'.$plan['clave'].':'.$s['id_servicio'],
            ], desdeRecepcion: true)->estado, $plan['sesiones']);
        }, 3);
    }
}
