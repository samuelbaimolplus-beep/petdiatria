<?php

namespace App\Modulos\ServiciosProfesionales\Services;

use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Support\Facades\DB;

class HabilitarServiciosEstetica
{
    /** El catálogo completo es el valor inicial; una selección explícita siempre se respeta. */
    public function sincronizar(Profesional $profesional, ?array $seleccion = null): void
    {
        DB::transaction(function () use ($profesional, $seleccion) {
            if ($seleccion !== null) {
                $profesional->servicios()->sync($seleccion);
                $profesional->unsetRelation('servicios');

                return;
            }
            $estetico = $profesional->esEstetico();
            $obligatorios = $estetico
                ? Servicio::where('categoria', 'ESTETICA')->where('estado', 'ACTIVO')->pluck('id_servicio')->all()
                : [];

            if ($obligatorios !== []) {
                $profesional->servicios()->syncWithoutDetaching(array_fill_keys($obligatorios, ['estado' => 'ACTIVO']));
            }
            $profesional->unsetRelation('servicios');
        });
    }

    public function habilitarNuevoServicio(Servicio $servicio): void
    {
        if ($servicio->categoria !== 'ESTETICA' || $servicio->estado !== 'ACTIVO') {
            return;
        }
        foreach (Profesional::all() as $profesional) {
            if ($profesional->esEstetico()) {
                $profesional->servicios()->syncWithoutDetaching([$servicio->getKey() => ['estado' => 'ACTIVO']]);
            }
        }
    }

    public function actualizarTodos(): int
    {
        return DB::transaction(function () {
            $cantidad = 0;
            foreach (Profesional::all() as $profesional) {
                if ($profesional->esEstetico()) {
                    $this->sincronizar($profesional);
                    $cantidad++;
                }
            }

            return $cantidad;
        });
    }
}
