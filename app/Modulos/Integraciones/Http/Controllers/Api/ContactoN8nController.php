<?php

namespace App\Modulos\Integraciones\Http\Controllers\Api;

use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\Integraciones\Models\ContactoRecepcionN8n;
use App\Modulos\Integraciones\Services\ConversacionRecepcionN8n;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class ContactoN8nController
{
    public function store(Request $request): JsonResponse
    {
        $datos = $request->validate([
            'motivo' => ['required', 'string', 'max:250'],
            'clave' => ['required', 'string', 'max:100'],
        ]);
        /** @var Propietario $propietario */
        $propietario = $request->attributes->get('propietario_n8n');
        $contacto = ContactoRecepcionN8n::firstOrCreate([
            'id_propietario' => $propietario->getKey(),
            'clave' => $datos['clave'],
        ], [
            'canal_id' => $request->header('X-Petdiatria-Canal'),
            'motivo' => $datos['motivo'],
        ]);
        abort_unless($contacto->motivo === $datos['motivo'], 409, 'La clave ya corresponde a otra solicitud.');

        return response()->json([
            'message' => ConversacionRecepcionN8n::habilitado($contacto->id_propietario, $contacto->canal_id)
                ? 'Recepción recibió tu solicitud. Te avisaremos aquí cuando comience la atención.'
                : 'Recepción recibió tu solicitud. Te contactará con los datos de tu cuenta.',
        ], 202);
    }
}
