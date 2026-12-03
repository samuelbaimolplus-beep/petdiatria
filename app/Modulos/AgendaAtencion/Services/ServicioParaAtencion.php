<?php

namespace App\Modulos\AgendaAtencion\Services;

use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Validation\ValidationException;

class ServicioParaAtencion
{
    /** Debe llamarse dentro de la transacción que guarda la asignación. */
    public function obtenerActivo(int $id, string $campo = 'id_servicio'): Servicio
    {
        $servicio = Servicio::whereKey($id)->lockForUpdate()->first();
        if (! $servicio || $servicio->estado !== 'ACTIVO') {
            throw ValidationException::withMessages([
                $campo => 'El servicio no está disponible. Selecciona un servicio activo.',
            ]);
        }

        return $servicio;
    }
}
