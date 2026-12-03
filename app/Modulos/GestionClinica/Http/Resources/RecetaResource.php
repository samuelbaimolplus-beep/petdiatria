<?php

namespace App\Modulos\GestionClinica\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class RecetaResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id_receta,
            'fechaHora' => $this->fecha_hora,
            'indicacionesGenerales' => $this->indicaciones_generales,
            'atencion_veterinaria' => $this->whenLoaded('atencionVeterinaria', fn () => ['id' => $this->atencionVeterinaria?->id_atencion, 'tipo' => $this->atencionVeterinaria?->tipo]),
        ];
    }
}
