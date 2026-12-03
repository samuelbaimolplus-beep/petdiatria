<?php

namespace App\Modulos\ServiciosEspeciales\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class PaqueteResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id_paquete,
            'nombre' => $this->nombre,
            'descripcion' => $this->descripcion,
            'precio' => $this->precio,
            'estado' => $this->estado,
            'cantidad_asistencias' => (int) $this->detallePaquetes->sum('cantidad_incluida'),
            'servicios' => $this->detallePaquetes->map(fn ($d) => ['id_servicio' => $d->id_servicio, 'cantidad_incluida' => $d->cantidad_incluida])->values(),
        ];
    }
}
