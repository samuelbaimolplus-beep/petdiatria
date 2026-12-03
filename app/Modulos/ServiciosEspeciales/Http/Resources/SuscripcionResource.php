<?php

namespace App\Modulos\ServiciosEspeciales\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class SuscripcionResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id_suscripcion,
            'fechaInicio' => $this->fecha_inicio,
            'fechaFin' => $this->fecha_fin,
            'estado' => $this->estado,
            'paciente' => $this->whenLoaded('paciente', fn () => ['id' => $this->paciente?->id_paciente, 'nombre' => $this->paciente?->nombre]),
            'paquete' => $this->whenLoaded('paquete', fn () => ['id' => $this->paquete?->id_paquete, 'nombre' => $this->paquete?->nombre]),
        ];
    }
}
