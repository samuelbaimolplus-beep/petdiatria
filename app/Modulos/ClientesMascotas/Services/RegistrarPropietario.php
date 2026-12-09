<?php

namespace App\Modulos\ClientesMascotas\Services;

use App\Modulos\AdministracionSeguridad\Models\Cuenta;
use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\ClientesMascotas\Models\Propietario;
use Illuminate\Support\Facades\DB;

class RegistrarPropietario
{
    public function ejecutar(array $datos): Propietario
    {
        return DocumentoPersona::guardar(fn () => DB::transaction(
            fn () => $this->ficha(Persona::create($datos)),
        ));
    }

    public function ficha(Persona $persona): Propietario
    {
        $propietario = Propietario::firstOrCreate(['id_persona' => $persona->getKey()]);
        Cuenta::firstOrCreate(['id_propietario' => $propietario->getKey()], [
            'saldo_pendiente' => 0.00,
            'limite_credito' => 0.00,
            'estado' => 'ACTIVA',
        ]);

        return $propietario;
    }
}
