<?php

namespace App\Modulos\ClientesMascotas\Services;

use App\Modulos\ClientesMascotas\Models\Paciente;
use Illuminate\Database\Eloquent\Builder;

class SelectorPacientes
{
    public function consulta(bool $conPropietario = false): Builder
    {
        return Paciente::with(['propietario.persona', 'raza', 'especieSinRaza'])
            ->where('estado', 'ACTIVO')
            ->when($conPropietario, fn (Builder $q) => $q->whereNotNull('id_propietario'));
    }

    public function seleccion(mixed $id, bool $conPropietario = false): ?Paciente
    {
        return filter_var($id, FILTER_VALIDATE_INT, ['options' => ['min_range' => 1]]) !== false
            ? $this->consulta($conPropietario)->find((int) $id)
            : null;
    }

    public function datos(Paciente $paciente): array
    {
        $persona = $paciente->propietario?->persona;
        $nombre = $persona ? implode(' ', array_filter([$persona->nombre, $persona->apellido1, $persona->apellido2])) : null;

        return [
            'id' => $paciente->id_paciente,
            'titulo' => $paciente->nombre,
            'subtitulo' => $paciente->raza?->nombre ?? $paciente->especieSinRaza?->nombre,
            'propietario' => $nombre,
            'documento' => $persona?->documento,
            'especie' => $paciente->id_especie,
        ];
    }

    public function buscar(string $texto, bool $conPropietario): Builder
    {
        $consulta = $this->consulta($conPropietario)->orderBy('nombre')->orderBy('id_paciente');
        $acentos = 'áéíóúüñàèìòùâêîôûäëïöÿãõç';
        $sinAcentos = 'aeiouunaeiouaeiouaeioyaoc';
        $texto = strtr(mb_strtolower($texto), array_combine(mb_str_split($acentos), str_split($sinAcentos)));

        foreach (preg_split('/\s+/u', $texto, -1, PREG_SPLIT_NO_EMPTY) as $termino) {
            $termino = '%'.strtr(ltrim($termino, '#'), ['!'=>'!!', '%'=>'!%', '_'=>'!_']).'%';
            $consulta->where(function (Builder $q) use ($termino, $acentos, $sinAcentos) {
                $q->whereRaw("translate(lower(pacientes.nombre), ?, ?) LIKE ? ESCAPE '!'", [$acentos, $sinAcentos, $termino])
                    ->orWhereRaw("CAST(pacientes.id_paciente AS TEXT) LIKE ? ESCAPE '!'", [$termino])
                    ->orWhereHas('propietario.persona', fn (Builder $p) => $p->whereRaw(
                        "translate(lower(concat_ws(' ', nombre, apellido1, apellido2, documento)), ?, ?) LIKE ? ESCAPE '!'",
                        [$acentos, $sinAcentos, $termino],
                    ));
            });
        }

        return $consulta;
    }
}
