<?php

namespace App\Modulos\ComprasProveedores\Http\Resources;

use Illuminate\Http\Request;
use Illuminate\Http\Resources\Json\JsonResource;

class ProveedorResource extends JsonResource
{
    /**
     * Transform the resource into an array.
     *
     * @return array<string, mixed>
     */
    public function toArray(Request $request): array
    {
        return [
            'id' => $this->id_proveedor,
            'nombre' => $this->nombre,
            'nit' => $this->nit,
            'tipo_productos' => $this->tipo_productos,
            'telefono' => $this->telefono,
            'email' => $this->email,
            'direccion' => $this->direccion,
            'estado' => $this->estado,
        ];
    }
}
