<?php

namespace App\Modulos\AgendaAtencion\Services;

use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class DuracionCita
{
    /** Devuelve minutos por servicio; ante reglas ambiguas o datos faltantes no adivina. */
    public function calcular(int $pacienteId, array $servicios): array
    {
        $paciente = Paciente::with('raza.especie')->findOrFail($pacienteId);
        foreach (Servicio::whereIn('id_servicio', $servicios)->get() as $servicio) {
            $servicio->validarEspecie($paciente->raza?->especie);
        }
        $peso = DB::table('registro_signos_vitales as r')
            ->join('atenciones as a', 'a.id_atencion', '=', 'r.id_atencion')
            ->where('a.id_paciente', $pacienteId)->whereNotNull('r.peso')
            ->orderByDesc('r.fecha_hora')->orderByDesc('r.id_registro_signos')->value('r.peso');
        $resultado = [];
        foreach (array_unique($servicios) as $servicio) {
            $reglasDeEspecie = TiempoEstimado::with('ajustesTiempoRaza')
                ->where('id_servicio', $servicio)->where('id_especie', $paciente->raza?->id_especie)->get();
            if ($reglasDeEspecie->isEmpty()) {
                throw ValidationException::withMessages(['id_servicio' => "El servicio #{$servicio} no tiene una duración configurada para la especie de esta mascota."]);
            }

            $generales = $reglasDeEspecie->filter(fn ($regla) => $regla->esGeneral());
            $reglas = $reglasDeEspecie->reject(fn ($regla) => $regla->esGeneral())->filter(
                fn ($regla) => $peso !== null
                    && ($regla->peso_min === null || $peso >= $regla->peso_min)
                    && ($regla->peso_max === null || $peso <= $regla->peso_max)
            );
            if ($reglas->isEmpty()) {
                $reglas = $generales;
            }
            if ($reglas->isEmpty()) {
                $motivo = $peso === null
                    ? 'requiere que la mascota tenga un peso registrado en sus signos vitales.'
                    : 'no tiene una duración configurada para el peso registrado de esta mascota.';
                throw ValidationException::withMessages(['id_servicio' => "El servicio #{$servicio} {$motivo}"]);
            }
            if ($reglas->count() !== 1 || $generales->count() > 1) {
                throw ValidationException::withMessages(['id_servicio' => "La duración del servicio #{$servicio} no está definida de forma única para este paciente; revise especie, peso y configuración."]);
            }
            $regla = $reglas->first();
            $ajustes = $regla->ajustesTiempoRaza->where('id_raza', $paciente->id_raza);
            if ($ajustes->count() > 1) {
                throw ValidationException::withMessages(['id_servicio' => "Hay varios ajustes de raza para el servicio #{$servicio}."]);
            }
            $minutos = $ajustes->isNotEmpty() ? $ajustes->first()->duracion_minutos : $regla->duracion_minutos;
            if (! is_numeric($minutos) || $minutos <= 0) {
                throw ValidationException::withMessages(['id_servicio' => "Falta configurar la duración del servicio #{$servicio}."]);
            }
            $resultado[$servicio] = (int) $minutos;
        }
        return $resultado;
    }
}
