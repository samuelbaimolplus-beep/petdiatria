<?php

namespace App\Modulos\GestionClinica\Services;

use App\Modulos\GestionClinica\Models\Tratamiento;
use Illuminate\Support\Facades\Validator;

class DatosTratamiento
{
    public function validar(array $datos, ?Tratamiento $actual = null): array
    {
        if (array_key_exists('instrucciones', $datos) && ! array_key_exists('indicaciones', $datos)) {
            $datos['indicaciones'] = $datos['instrucciones'];
        }
        $datos = array_merge($actual?->toArray() ?? [], $datos);
        if (empty($datos['descripcion']) && ! empty($datos['medicamento'])) {
            $datos['descripcion'] = $datos['medicamento'];
        }
        $datos['fecha_inicio'] = $datos['fecha_inicio'] ?? now()->toDateString();
        $datos['estado'] = $datos['estado'] ?? 'ACTIVO';

        return Validator::make($datos, [
            'descripcion' => ['required', 'string'], 'indicaciones' => ['nullable', 'string'],
            'fecha_inicio' => ['required', 'date'], 'fecha_fin' => ['nullable', 'date', 'after_or_equal:fecha_inicio'],
            'estado' => ['required', 'in:ACTIVO,SUSPENDIDO,COMPLETADO'], 'observaciones' => ['nullable', 'string'],
            'medicamento' => ['nullable', 'string', 'max:255'], 'dosis' => ['nullable', 'string', 'max:255'],
            'frecuencia' => ['nullable', 'string', 'max:255'], 'via_administracion' => ['nullable', 'string', 'max:255'],
            'duracion_dias' => ['nullable', 'integer', 'min:1', 'max:3650'],
        ])->validate();
    }
}
