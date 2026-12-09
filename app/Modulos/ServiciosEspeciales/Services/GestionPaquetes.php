<?php

namespace App\Modulos\ServiciosEspeciales\Services;

use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\CajaPagos\Services\Moneda;
use App\Modulos\ServiciosEspeciales\Models\DetallePaquete;
use App\Modulos\ServiciosEspeciales\Models\Paquete;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class GestionPaquetes
{
    public function guardar(array $datos, ?Paquete $actual = null): Paquete
    {
        abort_unless(AccesoSuscripciones::configuraPaquetes(Auth::user(), 'write'), 403);
        if ($actual && ! array_key_exists('servicios', $datos)) {
            $datos['servicios'] = $actual->detallePaquetes()->get(['id_servicio', 'cantidad_incluida'])->toArray();
        }
        $base = $actual?->getAttributes() ?? ['estado' => 'ACTIVO'];
        $v = Validator::make(array_merge($base, $datos), [
            'tipo_paquete' => ['nullable', 'in:BANIOS_SEMANAL,BANIOS_QUINCENAL'],
            'nombre' => ['required', 'string', 'max:100'], 'descripcion' => ['nullable', 'string', 'max:2000'], 'precio' => ['required_without:tipo_paquete', 'nullable', 'numeric', 'min:0', 'max:99999999.99', 'decimal:0,2'],
            'es_promocion' => ['sometimes', 'boolean'],
            'vigente_desde' => ['nullable', 'date_format:Y-m-d'],
            'vigente_hasta' => ['nullable', 'date_format:Y-m-d'],
            'id_especie_promocion' => ['nullable', 'integer', 'exists:especies,id_especie'],
            'descuento_porcentaje' => ['nullable', 'numeric', 'decimal:0,2', 'between:0,100'],
            'estado' => ['required', 'in:ACTIVO,INACTIVO'], 'servicios' => ['required', 'array', 'min:1'],
            'servicios.*.id_servicio' => ['required', 'integer', 'distinct', 'exists:servicios,id_servicio'], 'servicios.*.cantidad_incluida' => ['required', 'integer', 'min:1', 'max:100000'],
        ])->validate();

        if (isset($v['vigente_desde'], $v['vigente_hasta']) && $v['vigente_hasta'] < $v['vigente_desde']) {
            throw ValidationException::withMessages(['vigente_hasta' => 'La fecha final debe ser igual o posterior a la inicial.']);
        }
        $v['descuento_porcentaje'] ??= 0;
        $modalidad = PrecioPaqueteBanios::MODALIDADES[$v['tipo_paquete'] ?? ''] ?? null;
        if ($modalidad) {
            abort_unless(Schema::hasColumn('paquetes', 'tipo_paquete'), 503, 'El esquema IMP01 no está disponible.');
            if (! empty($v['es_promocion']) || count($v['servicios']) !== 1) {
                throw ValidationException::withMessages(['servicios' => 'Seleccione un único servicio de baño para el paquete.']);
            }
            $v['servicios'] = array_values($v['servicios']);
            $v['servicios'][0]['cantidad_incluida'] = $modalidad['sesiones'];
            $v['frecuencia_dias'] = $modalidad['frecuencia'];
        } elseif ($actual?->tipo_paquete) {
            throw ValidationException::withMessages(['tipo_paquete' => 'Seleccione una modalidad de baños.']);
        }

        return DB::transaction(function () use ($v, $actual, $modalidad) {
            $p = $actual ? Paquete::whereKey($actual->id_paquete)->lockForUpdate()->firstOrFail() : new Paquete;
            $anteriores = $p->exists ? $p->detallePaquetes()->pluck('cantidad_incluida', 'id_servicio')->map(fn ($x) => (int) $x)->all() : [];
            $nuevos = collect($v['servicios'])->pluck('cantidad_incluida', 'id_servicio')->map(fn ($x) => (int) $x)->all();
            ksort($anteriores);
            ksort($nuevos);
            $servicios = Servicio::with('tarifasEspecie')->whereIn('id_servicio', array_keys($nuevos))->orderBy('id_servicio')->lockForUpdate()->get()->keyBy('id_servicio');
            if ($modalidad) {
                $banio = $servicios->first();
                if (! $banio?->es_banio || ($banio->estado !== 'ACTIVO' && $v['estado'] === 'ACTIVO')) {
                    throw ValidationException::withMessages(['servicios' => 'Seleccione un servicio de baño activo.']);
                }
                $referencias = [];
                foreach (PrecioPaqueteBanios::tarifas($banio) as $especie => $tarifa) {
                    if ($especie === 'base' && (float) $tarifa <= 0 && $banio->tarifasEspecie->isNotEmpty()) {
                        continue;
                    }
                    $referencias[$especie] = PrecioPaqueteBanios::calcular((string) $tarifa, $modalidad['sesiones'], (string) $v['descuento_porcentaje']);
                }
                // Columna heredada del catálogo. Los importes por especie se calculan al cotizar.
                $v['precio'] = $banio->tarifasEspecie->isEmpty() ? $referencias['base']['total'] : '0.00';
            }
            if ($p->exists && $p->suscripciones()->where(function ($q) use ($modalidad) {
                if ($modalidad) {
                    $q->where('arquitectura_imp01', false);
                }
            })->exists() && (! empty($v['es_promocion']) || $anteriores !== $nuevos || Moneda::centavos($p->precio) !== Moneda::centavos($v['precio']) || $p->nombre !== $v['nombre'])) {
                throw ValidationException::withMessages(['servicios' => 'El paquete tiene suscripciones: conserve precio/contenido/nombre y cree otro paquete para una oferta diferente.']);
            }
            foreach ($nuevos as $id => $cantidad) {
                if (! isset($servicios[$id]) || ($servicios[$id]->estado !== 'ACTIVO' && (! isset($anteriores[$id]) || $anteriores[$id] !== $cantidad))) {
                    throw ValidationException::withMessages(['servicios' => 'No se pueden incorporar prestaciones inactivas.']);
                }
            }
            $antes = $p->exists ? $p->toArray() : null;
            $p->fill(array_intersect_key($v, array_flip(['nombre', 'descripcion', 'precio', 'estado', 'es_promocion', 'vigente_desde', 'vigente_hasta', 'id_especie_promocion', 'descuento_porcentaje', 'tipo_paquete', 'frecuencia_dias'])))->save();
            // Actualiza diferencias sin borrar referencias históricas innecesariamente.
            $p->detallePaquetes()->whereNotIn('id_servicio', array_keys($nuevos))->delete();
            foreach ($nuevos as $id => $cantidad) {
                DetallePaquete::updateOrCreate(['id_paquete' => $p->id_paquete, 'id_servicio' => $id], ['cantidad_incluida' => $cantidad]);
            }
            AuditService::log($actual ? 'EDITAR_PAQUETE' : 'CREAR_PAQUETE', 'PAQUETES', ['antes' => $antes, 'despues' => $p->toArray(), 'servicios' => $nuevos], $p);

            return $p;
        });
    }
}
