<?php

namespace App\Modulos\Integraciones\Http\Controllers\Api;

use App\Modulos\Integraciones\Services\AltaPropietarioN8n;
use Illuminate\Http\JsonResponse;
use Illuminate\Http\Request;

class AltaPropietarioN8nController
{
    private const DATOS = [
        'documento' => ['required', 'string', 'max:20'],
        'nombre' => ['required', 'string', 'max:50'],
        'apellido1' => ['required', 'string', 'max:50'],
        'apellido2' => ['nullable', 'string', 'max:50'],
        'telefono' => ['nullable', 'string', 'max:20'],
        'email' => ['required', 'email', 'max:100'],
        'direccion' => ['nullable', 'string', 'max:200'],
    ];

    private const MENSAJES = [
        'documento.required' => 'Escribe tu carnet de identidad.',
        'documento.max' => 'El carnet admite hasta 20 caracteres.',
        'nombre.required' => 'Escribe tu nombre.',
        'nombre.max' => 'El nombre admite hasta 50 caracteres.',
        'apellido1.required' => 'Escribe tu primer apellido.',
        'apellido1.max' => 'El primer apellido admite hasta 50 caracteres.',
        'email.required' => 'Escribe tu correo electrónico.',
        'email.email' => 'Escribe una dirección de correo válida, por ejemplo ana@example.com.',
        'email.max' => 'La dirección de correo admite hasta 100 caracteres.',
        'codigo.required' => 'Escribe el código del último correo.',
        'codigo.regex' => 'El código debe tener exactamente seis dígitos.',
    ];

    public function solicitar(Request $request, AltaPropietarioN8n $alta): JsonResponse
    {
        $valido = $request->validate(self::DATOS + ['canal_id' => VerificacionN8nController::CANAL], self::MENSAJES);
        $alta->solicitar($valido['canal_id'], $this->datos($valido));

        return response()->json(['message' => 'Si podemos procesar el alta, enviaremos un código al correo indicado. Si no lo recibes, contacta a recepción.'], 202);
    }

    public function confirmar(Request $request, AltaPropietarioN8n $alta): JsonResponse
    {
        $valido = $request->validate(self::DATOS + [
            'canal_id' => VerificacionN8nController::CANAL,
            'codigo' => ['required', 'string', 'regex:/\A[0-9]{6}\z/'],
        ], self::MENSAJES);

        if (! $alta->confirmar($valido['canal_id'], $this->datos($valido), $valido['codigo'])) {
            return response()->json(['message' => 'No pudimos confirmar el alta. Si necesitas ayuda, contacta a recepción.'], 401);
        }

        return response()->json(['message' => 'Propietario registrado.'], 201);
    }

    private function datos(array $valido): array
    {
        return array_intersect_key(array_replace(array_fill_keys(array_keys(self::DATOS), null), $valido), self::DATOS);
    }
}
