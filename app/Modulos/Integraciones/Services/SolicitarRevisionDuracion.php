<?php

namespace App\Modulos\Integraciones\Services;

use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\Integraciones\Models\ContactoRecepcionN8n;
use Illuminate\Support\Facades\DB;

class SolicitarRevisionDuracion
{
    /**
     * @param  list<int|string>  $servicios
     * @return list<int>
     */
    public function registrar(Paciente $paciente, array $servicios, string $fecha, string $canal, bool $coordinarHorario = false): array
    {
        return DB::transaction(function () use ($paciente, $servicios, $fecha, $canal, $coordinarHorario): array {
            $contactos = [];
            foreach ($servicios as $servicio) {
                $tipo = $coordinarHorario ? 'horario:' : 'duracion:';
                $clave = $tipo.hash('sha256', implode(':', [$paciente->getKey(), $servicio, $fecha]));
                $contacto = ContactoRecepcionN8n::firstOrCreate([
                    'id_propietario' => $paciente->id_propietario,
                    'clave' => $clave,
                ], [
                    'canal_id' => $canal,
                    'id_paciente' => $paciente->getKey(),
                    'id_servicio' => $servicio,
                    'fecha_preferida' => $fecha,
                    'motivo' => $coordinarHorario
                        ? 'Coordinar con el cliente un horario para el servicio solicitado.'
                        : 'Revisar los datos necesarios para estimar la duración del servicio y coordinar la cita.',
                ]);
                $contactos[] = $contacto->getKey();
            }

            return $contactos;
        }, 3);
    }
}
