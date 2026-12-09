<?php

namespace App\Modulos\ServiciosEspeciales\Services;

use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\AgendaAtencion\Services\ConsultarDisponibilidad;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Carbon\Carbon;
use Illuminate\Support\Collection;
use Illuminate\Validation\ValidationException;

class AgendaSesionesSuscripcion
{
    public function __construct(private AgendaCitas $agenda, private ConsultarDisponibilidad $disponibilidad) {}

    public function habilitados(int $servicio): Collection
    {
        return Profesional::where('estado', 'ACTIVO')->with(['persona', 'horarios'])
            ->whereHas('servicios', fn ($q) => $q->where('servicios.id_servicio', $servicio)->where('profesional_servicio.estado', 'ACTIVO'))
            ->orderBy('id_persona')->get();
    }

    public function disponibles(int $paciente, Collection $habilitados, Carbon $inicio, Carbon $fin, ?int $excluir = null): Collection
    {
        if ($this->agenda->motivoHorarioNoReservable($inicio) || ! $this->agenda->pacienteDisponible($paciente, $inicio, $fin, $excluir)) {
            return collect();
        }

        return $habilitados->filter(fn ($p) => $this->agenda->disponible($p, $inicio, $fin, $excluir))->values();
    }

    public function seleccionar(int $paciente, int $servicio, Carbon $inicio, Carbon $fin, int $numero, ?int $preferido = null, ?int $excluir = null, ?string $limite = null): Profesional
    {
        $habilitados = $this->habilitados($servicio);
        $disponibles = $this->disponibles($paciente, $habilitados, $inicio, $fin, $excluir);
        $seleccion = $preferido ? $disponibles->firstWhere('id_persona', $preferido) : $disponibles->first();
        if (! $seleccion) {
            $alternativas = $this->alternativas($paciente, $servicio, $habilitados, $inicio, $fin, $limite, $excluir);
            throw ValidationException::withMessages(['fecha_hora' => $this->mensaje($numero, $inicio, $disponibles, $alternativas)]);
        }

        return $seleccion;
    }

    public function alternativas(int $paciente, int $servicio, Collection $habilitados, Carbon $inicio, Carbon $fin, ?string $limite, ?int $excluir = null): array
    {
        if ($habilitados->isEmpty()) {
            return [];
        }
        $minutos = (int) $inicio->diffInMinutes($fin);
        $fecha = $inicio->copy()->startOfDay();
        $ultima = $fecha->copy()->addDays(7)->toDateString();
        $ultima = min($ultima, $limite ?? $ultima);
        $opciones = collect();
        while ($fecha->toDateString() <= $ultima && $opciones->count() < 6) {
            $grupos = $this->disponibilidad->consultar($fecha, $minutos, servicios: [$servicio], excluirCita: $excluir, pacienteId: $paciente);
            $opciones = $opciones->concat(collect($grupos)
                ->filter(fn ($grupo) => $habilitados->contains('id_persona', $grupo['id_profesional']))
                ->flatMap(fn ($grupo) => collect($grupo['slots'])->map(fn ($slot) => [
                    'inicio' => str_replace(' ', 'T', substr($slot['inicio'], 0, 16)),
                    'id' => $grupo['id_profesional'], 'nombre' => $grupo['nombre'],
                ])));
            $fecha->addDay();
        }
        return $opciones->sortBy(fn ($opcion) => abs(Carbon::parse($opcion['inicio'], AgendaCitas::ZONA)->timestamp - $inicio->timestamp))
            ->take(6)->values()->all();
    }

    public function mensaje(int $numero, Carbon $inicio, Collection $disponibles, array $alternativas): string
    {
        $mensaje = 'Sesión '.$numero.' ('.$inicio->format('d/m/Y H:i').') sin disponibilidad para la asignación solicitada.';
        if ($disponibles->isNotEmpty()) {
            return $mensaje.' Profesionales disponibles a esa hora: '.$disponibles->map(self::nombre(...))->implode(', ').'.';
        }
        if ($alternativas) {
            return $mensaje.' Alternativas: '.collect($alternativas)->map(fn ($a) => str_replace('T', ' ', $a['inicio']).' con '.$a['nombre'])->implode(', ').'.';
        }

        return $mensaje.' Consulte otro día u horario.';
    }

    public static function nombre(Profesional $profesional): string
    {
        return trim($profesional->persona?->nombre.' '.$profesional->persona?->apellido1);
    }
}
