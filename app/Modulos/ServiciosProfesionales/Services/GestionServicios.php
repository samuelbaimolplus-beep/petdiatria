<?php

namespace App\Modulos\ServiciosProfesionales\Services;

use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\ClientesMascotas\Models\Raza;
use App\Modulos\ClientesMascotas\Models\Especie;
use App\Modulos\InventarioProductos\Services\AccesoInventario;
use App\Modulos\ServiciosProfesionales\Models\AjusteTiempoRaza;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class GestionServicios
{
    public function guardar(array $datos, ?Servicio $actual = null): Servicio
    {
        AccesoInventario::admin('servicios');
        $v = Validator::make(array_merge($actual?->toArray() ?? ['estado' => 'ACTIVO'], $datos), [
            'nombre' => ['required', 'string', 'max:100'], 'categoria' => ['required', 'in:VETERINARIA,ESTETICA,CIRUGIA,LABORATORIO,OTRO'],
            'precio_base' => ['required', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'], 'descripcion' => ['nullable', 'string', 'max:2000'],
            'observaciones' => ['nullable', 'string', 'max:2000'], 'disponible_domicilio' => ['nullable', 'boolean'], 'estado' => ['required', 'in:ACTIVO,INACTIVO'],
            'duracion_minutos_defecto' => [$actual ? 'nullable' : 'required', 'integer', 'min:5', 'max:480'],
            'id_especie_defecto' => [$actual ? 'nullable' : 'required', 'integer', 'exists:especies,id_especie'],
        ])->validate();

        return DB::transaction(function () use ($v, $actual) {
            $s = $actual ? Servicio::whereKey($actual->id_servicio)->lockForUpdate()->firstOrFail() : new Servicio;
            $antes = $s->exists ? $s->toArray() : null;
            $s->fill(array_diff_key($v, array_flip(['duracion_minutos_defecto', 'id_especie_defecto'])))->save();
            if (! $actual && $s->categoria === 'ESTETICA') {
                app(HabilitarServiciosEstetica::class)->habilitarNuevoServicio($s);
            }
            if (! $actual) {
                $this->regla($s, ['id_especie' => $v['id_especie_defecto'], 'duracion_minutos' => $v['duracion_minutos_defecto']]);
            }
            AuditService::log($actual ? 'EDITAR_SERVICIO' : 'CREAR_SERVICIO', 'SERVICIOS', ['antes' => $antes, 'despues' => $s->toArray()], $s);

            return $s;
        });
    }

    public function regla(Servicio $servicio, array $datos, ?TiempoEstimado $actual = null): TiempoEstimado
    {
        AccesoInventario::admin('servicios');
        $v = Validator::make(array_merge($actual?->toArray() ?? [], $datos), [
            'id_especie' => ['required', 'integer', 'exists:especies,id_especie'], 'peso_min' => ['nullable', 'numeric', 'min:0', 'max:9999.99', 'decimal:0,2'],
            'peso_max' => ['nullable', 'numeric', 'min:0', 'max:9999.99', 'decimal:0,2'], 'duracion_minutos' => ['required', 'integer', 'min:5', 'max:480'],
            'ajustes' => ['nullable', 'array'], 'ajustes.*.id_raza' => ['required', 'integer', 'distinct', 'exists:razas,id_raza'],
            'ajustes.*.duracion_minutos' => ['required', 'integer', 'min:5', 'max:480'],
        ])->validate();

        return DB::transaction(function () use ($servicio, $v, $actual, $datos) {
            Servicio::whereKey($servicio->id_servicio)->lockForUpdate()->firstOrFail();
            $servicio->validarEspecie(Especie::find($v['id_especie']), 'id_especie');
            if ($actual && (int) $actual->id_servicio !== (int) $servicio->id_servicio) {
                abort(404);
            }
            $min = $v['peso_min'] ?? null;
            $max = $v['peso_max'] ?? null;
            if ($min !== null && $max !== null && $min > $max) {
                throw ValidationException::withMessages(['peso_max' => 'El peso máximo debe ser mayor o igual al mínimo.']);
            }
            $esGeneral = $min === null && $max === null;
            foreach ($servicio->tiemposEstimados()->where('id_especie', $v['id_especie'])->where('id_tiempo_estimado', '!=', $actual?->id_tiempo_estimado ?? 0)->get() as $r) {
                if ($esGeneral && $r->esGeneral()) {
                    throw ValidationException::withMessages(['peso_min' => 'Ya existe una duración general para esta especie.']);
                }
                if ($esGeneral || $r->esGeneral()) {
                    continue;
                }
                if (($min ?? 0) <= ($r->peso_max ?? INF) && ($max ?? INF) >= ($r->peso_min ?? 0)) {
                    throw ValidationException::withMessages(['peso_min' => 'La regla se cruza con otra; los extremos están incluidos.']);
                }
            }
            $ajustes = $v['ajustes'] ?? [];
            foreach ($ajustes as $a) {
                if (! Raza::whereKey($a['id_raza'])->where('id_especie', $v['id_especie'])->exists()) {
                    throw ValidationException::withMessages(['ajustes' => 'La raza no pertenece a la especie.']);
                }
            }
            $r = $actual ? TiempoEstimado::whereKey($actual->id_tiempo_estimado)->lockForUpdate()->firstOrFail() : new TiempoEstimado;
            $antes = $r->exists ? $r->load('ajustesTiempoRaza')->toArray() : null;
            if ($actual && (int) $actual->id_especie !== (int) $v['id_especie'] && ! array_key_exists('ajustes', $datos) && $actual->ajustesTiempoRaza()->exists()) {
                throw ValidationException::withMessages(['id_especie' => 'Revise los ajustes de raza al cambiar la especie.']);
            }
            $r->fill(['id_servicio' => $servicio->id_servicio, 'id_especie' => $v['id_especie'], 'peso_min' => $min, 'peso_max' => $max, 'duracion_minutos' => $v['duracion_minutos']])->save();
            if (array_key_exists('ajustes', $datos) || ! empty($datos['ajustes_incluidos'])) {
                $r->ajustesTiempoRaza()->delete();
                foreach ($ajustes as $a) {
                    AjusteTiempoRaza::create(['id_tiempo_estimado' => $r->id_tiempo_estimado, 'id_raza' => $a['id_raza'], 'duracion_minutos' => $a['duracion_minutos']]);
                }
            }
            AuditService::log('GUARDAR_DURACION', 'SERVICIOS', ['antes' => $antes, 'despues' => $r->fresh()->load('ajustesTiempoRaza')->toArray()], $r);

            return $r;
        });
    }

    public function eliminar(TiempoEstimado $r): void
    {
        AccesoInventario::admin('servicios');
        DB::transaction(function () use ($r) {
            Servicio::whereKey($r->id_servicio)->lockForUpdate()->firstOrFail();
            AuditService::log('RETIRAR_DURACION', 'SERVICIOS', $r->toArray(), $r);
            $r->ajustesTiempoRaza()->delete();
            $r->delete();
        });
    }
}
