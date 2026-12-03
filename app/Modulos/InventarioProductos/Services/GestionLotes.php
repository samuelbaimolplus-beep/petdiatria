<?php

namespace App\Modulos\InventarioProductos\Services;

use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\InventarioProductos\Models\Lote;
use App\Modulos\InventarioProductos\Models\Producto;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Validator;
use Illuminate\Validation\ValidationException;

class GestionLotes
{
    public function obtener(Producto $p, array $datos, ?int $detalle = null, bool $recepcion = true): Lote
    {
        $v = Validator::make($datos, ['numero_lote' => ['required', 'string', 'max:50'], 'fecha_vencimiento' => ['required', 'date_format:Y-m-d']])->validate();
        $numero = strtoupper(trim($v['numero_lote']));
        if ($numero === '') {
            throw ValidationException::withMessages(['numero_lote' => 'Indique el número del lote.']);
        }
        if ($recepcion && $v['fecha_vencimiento'] < today()->toDateString()) {
            throw ValidationException::withMessages(['fecha_vencimiento' => 'No se puede recibir un lote vencido.']);
        }
        $coincidentes = $p->lotes()->get()->filter(fn ($l) => strtoupper(trim((string) $l->numero_lote)) === $numero);
        if ($coincidentes->count() > 1) {
            throw ValidationException::withMessages(['numero_lote' => 'Hay lotes históricos duplicados; corrija su identificación antes de operar.']);
        }
        if ($l = $coincidentes->first()) {
            if (! $l->numero_normalizado || substr((string) $l->fecha_vencimiento, 0, 10) !== $v['fecha_vencimiento'] || $l->estado !== 'ACTIVO') {
                throw ValidationException::withMessages(['numero_lote' => 'El lote existente está inactivo, pendiente de revisión o tiene otro vencimiento.']);
            }

            return $l;
        }

        return Lote::create(['id_producto' => $p->id_producto, 'id_detalle_compra' => $detalle, 'numero_lote' => trim($v['numero_lote']), 'numero_normalizado' => $numero, 'fecha_vencimiento' => $v['fecha_vencimiento'], 'estado' => 'ACTIVO']);
    }

    public function guardar(array $datos, ?Lote $actual = null): Lote
    {
        $v = Validator::make($datos, ['id_producto' => ['required', 'integer', 'exists:productos,id_producto'], 'numero_lote' => ['required', 'string', 'max:50'], 'fecha_vencimiento' => ['required', 'date_format:Y-m-d'], 'estado' => ['required', 'in:ACTIVO,INACTIVO'], 'justificacion' => [$actual ? 'required' : 'nullable', 'string', 'max:1000']])->validate();

        return DB::transaction(function () use ($v, $actual) {
            $p = Producto::whereKey($actual?->id_producto ?? $v['id_producto'])->lockForUpdate()->firstOrFail();
            AccesoInventario::catalogo($p);
            if (! $p->uso_catalogo) {
                AccesoInventario::admin('inventario');
            }
            if ($actual && (int) $actual->id_producto !== (int) $v['id_producto']) {
                throw ValidationException::withMessages(['id_producto' => 'El lote no se puede trasladar a otro producto.']);
            }
            if (! $actual) {
                $lote = $this->obtener($p, $v, null, false);
                AuditService::log('REGISTRAR_LOTE', 'INVENTARIO', ['numero' => $lote->numero_lote], $lote);

                return $lote;
            }
            $actual = Lote::whereKey($actual->id_lote)->lockForUpdate()->firstOrFail();
            $numero = strtoupper(trim($v['numero_lote']));
            if ($numero === '' || $p->lotes()->where('id_lote', '!=', $actual->id_lote)->get()->contains(fn ($l) => strtoupper(trim((string) $l->numero_lote)) === $numero)) {
                throw ValidationException::withMessages(['numero_lote' => 'Número de lote duplicado para este producto.']);
            }
            if ($v['estado'] === 'INACTIVO' && Existencias::saldo($p, $actual->id_lote) !== 0) {
                throw ValidationException::withMessages(['estado' => 'Resuelva la existencia del lote antes de desactivarlo.']);
            }
            $antes = $actual->toArray();
            $actual->update(['numero_lote' => trim($v['numero_lote']), 'numero_normalizado' => $numero, 'fecha_vencimiento' => $v['fecha_vencimiento'], 'estado' => $v['estado']]);
            AuditService::log('CORREGIR_LOTE', 'INVENTARIO', ['antes' => $antes, 'despues' => $actual->toArray(), 'motivo' => $v['justificacion']], $actual);

            return $actual;
        });
    }
}
