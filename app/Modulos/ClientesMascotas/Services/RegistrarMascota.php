<?php

namespace App\Modulos\ClientesMascotas\Services;

use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\GestionClinica\Models\FichaMedica;
use Illuminate\Support\Facades\DB;

class RegistrarMascota
{
    public function ejecutar(array $datos): Paciente
    {
        return DB::transaction(function () use ($datos): Paciente {
            $paciente = Paciente::create($datos);
            FichaMedica::firstOrCreate(['id_paciente' => $paciente->getKey()], [
                'fecha_apertura' => today()->toDateString(),
                'observaciones' => 'Ficha clínica abierta al registrar el paciente.',
            ]);

            return $paciente;
        });
    }
}
