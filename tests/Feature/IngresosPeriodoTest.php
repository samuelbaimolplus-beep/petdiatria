<?php

namespace Tests\Feature;

use App\Modulos\CajaPagos\Models\DetallePago;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class IngresosPeriodoTest extends TestCase
{
    public function test_ingresos_excluyen_anulados_y_respetan_los_limites_del_periodo(): void
    {
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');

        Schema::create('pagos', function (Blueprint $table) {
            $table->id('id_pago');
            $table->dateTime('fecha_hora');
            $table->string('estado')->nullable();
        });
        Schema::create('detalle_pagos', function (Blueprint $table) {
            $table->id('id_detalle_pago');
            $table->unsignedBigInteger('id_pago');
            $table->decimal('monto', 10, 2);
        });

        DB::table('pagos')->insert([
            ['id_pago' => 1, 'fecha_hora' => '2026-10-01 00:00:00', 'estado' => 'APLICADO'],
            ['id_pago' => 2, 'fecha_hora' => '2026-10-31 23:59:59.500000', 'estado' => null],
            ['id_pago' => 3, 'fecha_hora' => '2026-10-15 12:00:00', 'estado' => 'ANULADO'],
            ['id_pago' => 4, 'fecha_hora' => '2026-11-01 00:00:00', 'estado' => 'APLICADO'],
            ['id_pago' => 5, 'fecha_hora' => '2026-09-30 23:59:59', 'estado' => 'APLICADO'],
        ]);
        DB::table('detalle_pagos')->insert([
            ['id_pago' => 1, 'monto' => 100],
            ['id_pago' => 2, 'monto' => 20],
            ['id_pago' => 3, 'monto' => 50],
            ['id_pago' => 4, 'monto' => 70],
            ['id_pago' => 5, 'monto' => 80],
        ]);

        $desde = Carbon::parse('2026-10-01');
        $hasta = Carbon::parse('2026-10-31');
        $detalles = DetallePago::whereHas('pago', fn ($q) => $q->ingresosEnPeriodo($desde, $hasta))->get();

        $this->assertEqualsCanonicalizing([1, 2], $detalles->pluck('id_pago')->all());
        $this->assertEquals(120, $detalles->sum('monto'));
        $this->assertDatabaseHas('pagos', ['id_pago' => 3, 'estado' => 'ANULADO']);
    }
}
