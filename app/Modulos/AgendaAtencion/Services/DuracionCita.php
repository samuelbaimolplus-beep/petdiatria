<?php

namespace App\Modulos\AgendaAtencion\Services;

use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use Illuminate\Support\Facades\DB;

class DuracionCita
{
    /** Devuelve minutos por servicio; ante reglas ambiguas o datos faltantes no adivina. */
    public function calcular(int $pacienteId, array $servicios, bool $usarDeclarados = false): array
    {
        $paciente = Paciente::with(['raza.especie', 'especieSinRaza'])->findOrFail($pacienteId);
        foreach (Servicio::whereIn('id_servicio', $servicios)->get() as $servicio) {
            $servicio->validarEspecie($paciente->especie);
        }
        $peso = DB::table('registro_signos_vitales as r')
            ->join('atenciones as a', 'a.id_atencion', '=', 'r.id_atencion')
            ->where('a.id_paciente', $pacienteId)->whereNotNull('r.peso')
            ->orderByDesc('r.fecha_hora')->orderByDesc('r.id_registro_signos')->value('r.peso');
        $declarados = $usarDeclarados ? $paciente->datosReserva : null;
        $peso ??= $declarados?->peso_kg;
        $idRaza = $paciente->id_raza;
        if ($idRaza === null && $declarados?->raza?->id_especie === $paciente->id_especie) {
            $idRaza = $declarados?->id_raza;
        }
        $resultado = [];
        foreach (array_unique($servicios) as $servicio) {
            $reglasDeEspecie = TiempoEstimado::with('ajustesTiempoRaza')
                ->where('id_servicio', $servicio)->where('id_especie', $paciente->id_especie)->get();
            if ($reglasDeEspecie->isEmpty()) {
                throw DuracionNoDeterminada::withMessages(['id_servicio' => "El servicio #{$servicio} no tiene una duración configurada para la especie de esta mascota."]);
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
                if ($peso === null) {
                    throw DuracionNoDeterminada::necesita('peso_kg', "El servicio #{$servicio} requiere el peso de la mascota.");
                }

                throw DuracionNoDeterminada::withMessages(['id_servicio' => "El servicio #{$servicio} no tiene una duración configurada para el peso disponible de esta mascota."]);
            }
            if ($reglas->count() !== 1 || $generales->count() > 1) {
                throw DuracionNoDeterminada::withMessages(['id_servicio' => "La duración del servicio #{$servicio} no está definida de forma única para este paciente; revise especie, peso y configuración."]);
            }
            $regla = $reglas->first();
            if ($idRaza === null && $regla->ajustesTiempoRaza->isNotEmpty()) {
                throw DuracionNoDeterminada::necesita('id_raza', "Se necesita conocer la raza para calcular la duración del servicio #{$servicio}.");
            }

            $ajustes = $regla->ajustesTiempoRaza->where('id_raza', $idRaza);
            if ($ajustes->count() > 1) {
                throw DuracionNoDeterminada::withMessages(['id_servicio' => "Hay varios ajustes de raza para el servicio #{$servicio}."]);
            }
            $minutos = $ajustes->isNotEmpty() ? $ajustes->first()->duracion_minutos : $regla->duracion_minutos;
            if (! is_numeric($minutos) || $minutos <= 0) {
                throw DuracionNoDeterminada::withMessages(['id_servicio' => "Falta configurar la duración del servicio #{$servicio}."]);
            }
            $resultado[$servicio] = (int) $minutos;
        }

        return $resultado;
    }
}
