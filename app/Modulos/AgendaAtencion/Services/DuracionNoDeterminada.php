<?php

namespace App\Modulos\AgendaAtencion\Services;

use Illuminate\Validation\ValidationException;

class DuracionNoDeterminada extends ValidationException
{
    public ?string $dato = null;

    public static function necesita(string $dato, string $mensaje): self
    {
        $exception = self::withMessages(['id_servicio' => $mensaje]);
        $exception->dato = $dato;

        return $exception;
    }
}
