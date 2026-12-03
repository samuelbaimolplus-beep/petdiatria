<?php

namespace App\Modulos\ClientesMascotas\Services;

use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Validation\ValidationException;

class DocumentoPersona
{
    public const DUPLICADO = 'Ya existe una persona registrada con ese documento de identidad.';

    public static function guardar(callable $operacion): mixed
    {
        try {
            return $operacion();
        } catch (UniqueConstraintViolationException $exception) {
            $detalle = $exception->errorInfo[2] ?? '';
            if (str_contains($detalle, '"personas_documento_unique"')
                || str_contains($detalle, 'UNIQUE constraint failed: personas.documento')) {
                throw ValidationException::withMessages(['documento' => self::DUPLICADO]);
            }

            throw $exception;
        }
    }
}
