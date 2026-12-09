<?php

namespace App\Modulos\Integraciones\Services;

use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;

class FechaAgendaN8n
{
    public const ZONA = AgendaCitas::ZONA;

    public function hoy(): CarbonImmutable
    {
        return CarbonImmutable::today(self::ZONA);
    }

    public function interpretar(string $entrada): CarbonImmutable
    {
        $hoy = $this->hoy();
        if (preg_match('/\A(\d{4})-(\d{2})-(\d{2})\z/', $entrada, $partes)) {
            [, $anio, $mes, $dia] = $partes;
        } elseif (preg_match('/\A(\d{2})\/(\d{2})(?:\/(\d{2}|\d{4}))?\z/', $entrada, $partes)) {
            [, $dia, $mes] = $partes;
            $anio = $partes[3] ?? $hoy->year;
            if (isset($partes[3]) && strlen($partes[3]) === 2) {
                $anio = intdiv($hoy->year, 100) * 100 + (int) $partes[3];
            }
        } else {
            throw ValidationException::withMessages(['fecha' => 'Escribe la fecha como DD/MM, DD/MM/AA, DD/MM/AAAA o AAAA-MM-DD.']);
        }

        if (! checkdate((int) $mes, (int) $dia, (int) $anio)) {
            throw ValidationException::withMessages(['fecha' => 'Esa fecha no existe. Revisa el día, el mes y el año.']);
        }

        $fecha = CarbonImmutable::createMidnightDate((int) $anio, (int) $mes, (int) $dia, self::ZONA);
        if ($fecha->lt($hoy)) {
            throw ValidationException::withMessages(['fecha' => 'Esa fecha ya pasó. Elige hoy o una fecha futura.']);
        }

        return $fecha;
    }

    public function opciones(): array
    {
        $hoy = $this->hoy();

        return array_map(function (int $offset) use ($hoy): array {
            $fecha = $hoy->addDays($offset)->locale('es');
            $dia = match ($offset) {
                0 => 'Hoy',
                1 => 'Mañana',
                default => ucfirst($fecha->isoFormat('dddd')),
            };

            return ['fecha' => $fecha->toDateString(), 'label' => $dia.' — '.$fecha->format('d/m')];
        }, range(0, 6));
    }
}
