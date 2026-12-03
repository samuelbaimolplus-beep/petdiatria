<?php

namespace App\Modulos\CajaPagos\Services;

use Illuminate\Support\Facades\DB;

class ControlCaja
{
    public function ejecutar(callable $operacion): mixed
    {
        return DB::transaction(function () use ($operacion) {
            DB::table('control_caja')->where('id', 1)->lockForUpdate()->firstOrFail();

            return $operacion();
        }, 3);
    }
}
