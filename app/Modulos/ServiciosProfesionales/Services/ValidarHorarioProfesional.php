<?php

namespace App\Modulos\ServiciosProfesionales\Services;

use App\Modulos\ServiciosProfesionales\Models\HorarioProfesional;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\Rule;
use Illuminate\Validation\ValidationException;

class ValidarHorarioProfesional
{
    public function validar(array $datos, ?HorarioProfesional $actual = null): array
    {
        $datos['estado'] = $datos['estado'] ?? 'ACTIVO';
        $dias = [
            'Lunes' => 1, 'Martes' => 2, 'Miércoles' => 3, 'Miercoles' => 3,
            'Jueves' => 4, 'Viernes' => 5, 'Sábado' => 6, 'Sabado' => 6, 'Domingo' => 7,
            '1' => 1, '2' => 2, '3' => 3, '4' => 4, '5' => 5, '6' => 6, '7' => 7,
        ];

        $validated = Validator::make($datos, [
            'id_profesional' => ['required', 'integer', 'exists:profesionales,id_persona'],
            'dia_semana' => ['required', Rule::in(array_keys($dias))],
            'hora_inicio' => ['required', 'date_format:H:i,H:i:s'],
            'hora_fin' => ['required', 'date_format:H:i,H:i:s'],
            'estado' => ['nullable', Rule::in(['ACTIVO', 'INACTIVO'])],
        ], [
            'dia_semana.in' => 'Selecciona un día válido de la semana.',
            'hora_inicio.date_format' => 'Introduce una hora de inicio válida.',
            'hora_fin.date_format' => 'Introduce una hora de fin válida.',
        ])->validate();

        $validated['dia_semana'] = $dias[$validated['dia_semana']];
        foreach (['hora_inicio', 'hora_fin'] as $campo) {
            if (strlen($validated[$campo]) === 5) {
                $validated[$campo] .= ':00';
            }
        }

        if ($validated['hora_fin'] <= $validated['hora_inicio']) {
            throw ValidationException::withMessages([
                'hora_fin' => 'La hora de finalización debe ser posterior a la hora de inicio.',
            ]);
        }

        $conflicto = HorarioProfesional::where(fn ($q) => $q->whereNull('estado')->orWhereIn('estado', ['ACTIVO', '1', 'TRUE']))->where('id_profesional', $validated['id_profesional'])
            ->where('dia_semana', $validated['dia_semana'])
            ->where('hora_inicio', '<', $validated['hora_fin'])
            ->where('hora_fin', '>', $validated['hora_inicio']);
        if ($actual) {
            $conflicto->where('id_horario', '!=', $actual->id_horario);
        }

        if (($validated['estado'] ?? 'ACTIVO') === 'ACTIVO' && $conflicto->exists()) {
            throw ValidationException::withMessages([
                'hora_inicio' => 'El horario ingresado se solapa con otro turno del mismo día.',
            ]);
        }

        return $validated;
    }
}
