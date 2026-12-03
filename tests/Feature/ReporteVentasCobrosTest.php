<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Http\Controllers\Web\AtencionWebController;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\CajaPagos\Http\Controllers\Web\CajaWebController;
use App\Modulos\CajaPagos\Models\MetodoPago;
use App\Modulos\Reportes\Services\ReporteVentas;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Illuminate\Validation\ValidationException;
use Mockery;
use Tests\TestCase;

class ReporteVentasCobrosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
    }

    public function test_ventas_suman_operaciones_finalizadas_sin_volver_a_sumar_sus_pagos(): void
    {
        Schema::create('ventas', function (Blueprint $t) {
            $t->id('id_venta');
            $t->dateTime('fecha_hora');
            $t->string('estado');
            $t->decimal('total', 10, 2);
        });
        Schema::create('detalle_ventas', function (Blueprint $t) {
            $t->id('id_detalle_venta');
            $t->integer('id_venta');
            $t->integer('id_producto');
            $t->decimal('cantidad', 10, 2);
        });
        Schema::create('productos', function (Blueprint $t) {
            $t->id('id_producto');
            $t->string('nombre');
        });
        Schema::create('atenciones', function (Blueprint $t) {
            $t->id('id_atencion');
            $t->dateTime('fecha_hora_fin')->nullable();
            $t->string('estado');
            $t->decimal('total_final', 10, 2);
        });
        Schema::create('atencion_servicios', function (Blueprint $t) {
            $t->id('id_atencion_servicio');
            $t->integer('id_atencion');
            $t->integer('id_servicio');
            $t->decimal('cantidad', 10, 2);
        });
        Schema::create('servicios', function (Blueprint $t) {
            $t->id('id_servicio');
            $t->string('nombre');
        });
        Schema::create('pagos', function (Blueprint $t) {
            $t->id('id_pago');
            $t->dateTime('fecha_hora');
            $t->string('estado');
        });
        Schema::create('detalle_pagos', function (Blueprint $t) {
            $t->id('id_detalle_pago');
            $t->integer('id_pago');
            $t->decimal('monto', 10, 2);
        });
        DB::table('productos')->insert(['id_producto' => 1, 'nombre' => 'Producto']);
        DB::table('servicios')->insert(['id_servicio' => 1, 'nombre' => 'Consulta']);
        DB::table('ventas')->insert([
            ['id_venta' => 1, 'fecha_hora' => '2026-10-31 09:00:00', 'estado' => 'COMPLETADA', 'total' => 40],
            ['id_venta' => 2, 'fecha_hora' => '2026-10-31 09:00:00', 'estado' => 'ANULADA', 'total' => 500],
            ['id_venta' => 3, 'fecha_hora' => '2026-11-01 00:00:00', 'estado' => 'COMPLETADA', 'total' => 600],
        ]);
        DB::table('detalle_ventas')->insert(['id_venta' => 1, 'id_producto' => 1, 'cantidad' => 2]);
        DB::table('atenciones')->insert([
            ['id_atencion' => 1, 'fecha_hora_fin' => '2026-10-31 23:59:59', 'estado' => 'FINALIZADA', 'total_final' => 100],
            ['id_atencion' => 2, 'fecha_hora_fin' => null, 'estado' => 'EN_CURSO', 'total_final' => 300],
            ['id_atencion' => 3, 'fecha_hora_fin' => '2026-11-01 00:00:00', 'estado' => 'FINALIZADA', 'total_final' => 400],
        ]);
        DB::table('atencion_servicios')->insert([
            ['id_atencion' => 1, 'id_servicio' => 1, 'cantidad' => 1], ['id_atencion' => 2, 'id_servicio' => 1, 'cantidad' => 1], ['id_atencion' => 3, 'id_servicio' => 1, 'cantidad' => 1],
        ]);
        DB::table('pagos')->insert(['id_pago' => 1, 'fecha_hora' => '2026-10-31 14:00:00', 'estado' => 'COMPLETADO']);
        DB::table('detalle_pagos')->insert(['id_pago' => 1, 'monto' => 30]);
        $operaciones = app(ReporteVentas::class)->operaciones(Carbon::parse('2026-10-01'), Carbon::parse('2026-10-31'));
        $this->assertCount(2, $operaciones);
        $this->assertEquals(140, $operaciones->sum('monto'));
        $this->assertEqualsCanonicalizing(['Productos', 'Servicios'], $operaciones->pluck('tipo')->all());
        $this->assertStringContainsString('Consulta', $operaciones->first()['conceptos']);
        $this->assertEquals(30, DB::table('detalle_pagos')->sum('monto'));
    }

    public function test_finalizacion_no_suma_producto_de_consumo_interno_al_servicio(): void
    {
        Schema::create('control_caja', fn (Blueprint $t) => $t->integer('id')->primary());
        DB::table('control_caja')->insert(['id' => 1]);
        Schema::create('pagos', function (Blueprint $t) {
            $t->id('id_pago');
            $t->string('estado');
        });
        Schema::create('pago_atencions', function (Blueprint $t) {
            $t->id('id_pago_atencion');
            $t->integer('id_atencion');
            $t->integer('id_pago');
            $t->decimal('descuento_aplicado', 10, 2)->nullable();
            $t->decimal('monto_aplicado', 10, 2)->nullable();
        });
        Schema::create('atenciones', function (Blueprint $t) {
            $t->id('id_atencion');
            $t->dateTime('fecha_hora_fin')->nullable();
            $t->string('estado');
            $t->decimal('total_final', 10, 2);
            $t->text('observaciones')->nullable();
            $t->text('recomendaciones')->nullable();
        });
        Schema::create('atencion_veterinarias', fn (Blueprint $t) => $t->integer('id_atencion')->primary());
        Schema::create('atencion_servicios', function (Blueprint $t) {
            $t->id('id_atencion_servicio');
            $t->integer('id_atencion');
            $t->integer('id_servicio');
            $t->decimal('cantidad', 10, 2);
            $t->decimal('precio_unitario', 10, 2);
            $t->decimal('descuento', 10, 2);
        });
        Schema::create('uso_producto_atencions', function (Blueprint $t) {
            $t->id('id_uso');
            $t->integer('id_atencion');
            $t->integer('id_producto');
            $t->decimal('cantidad', 10, 2);
        });
        DB::table('atenciones')->insert(['id_atencion' => 1, 'estado' => 'EN_CURSO', 'total_final' => 0]);
        DB::table('atencion_servicios')->insert(['id_atencion' => 1, 'id_servicio' => 1, 'cantidad' => 1, 'precio_unitario' => 100, 'descuento' => 0]);
        DB::table('uso_producto_atencions')->insert(['id_atencion' => 1, 'id_producto' => 1, 'cantidad' => 2]);
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->shouldReceive('canAccessModule')->with('atenciones')->andReturn(true);
        Auth::shouldReceive('user')->andReturn($usuario);
        app(AtencionWebController::class)->finalizar(Request::create('/', 'POST'), 1);
        $this->assertDatabaseHas('atenciones', ['id_atencion' => 1, 'estado' => 'FINALIZADA', 'total_final' => 100]);
        $this->assertDatabaseHas('uso_producto_atencions', ['id_atencion' => 1, 'cantidad' => 2]);
    }

    public function test_cobro_rechaza_exceso_permite_pago_parcial_y_excluye_anulado_del_saldo(): void
    {
        $this->artisan('migrate:fresh')->assertExitCode(0);
        $usuario = Usuario::factory()->create();
        $rol = Rol::factory()->create(['nombre' => 'ADMIN', 'estado' => 'ACTIVO']);
        $usuario->roles()->attach($rol->id_rol);
        $this->actingAs($usuario);
        $metodo = MetodoPago::factory()->create(['nombre' => 'EFECTIVO', 'estado' => 'ACTIVO']);
        $atencion = Atencion::factory()->create(['id_cita' => null, 'total_final' => 100]);
        $otra = Atencion::factory()->create(['id_cita' => null, 'total_final' => 100]);
        $cobrar = fn ($monto) => app(CajaWebController::class)->procesarCobro(Request::create('/', 'POST', ['id_atencion' => $atencion->id_atencion, 'id_metodo_pago' => $metodo->id_metodo_pago, 'monto' => $monto]));
        try {
            $cobrar(120);
            $this->fail('Debe rechazar el exceso.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('monto', $e->errors());
        }
        $this->assertSame(0, DB::table('pagos')->count());
        $cobrar(40);
        $this->assertEquals(60, $atencion->fresh()->saldo_pendiente);
        try {
            $cobrar(70);
            $this->fail('Debe considerar el abono anterior.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('monto', $e->errors());
        }
        DB::table('pagos')->update(['estado' => 'ANULADO']);
        $this->assertEquals(100, $atencion->fresh()->saldo_pendiente);
        $cobrar(100);
        $this->assertEquals(0, $atencion->fresh()->saldo_pendiente);
        app(CajaWebController::class)->procesarCobro(Request::create('/', 'POST', ['id_atencion' => $otra->id_atencion, 'id_metodo_pago' => $metodo->id_metodo_pago, 'monto' => 90, 'descuento' => 10, 'motivo_descuento' => 'Promoción autorizada']));
        $this->assertEquals(90, $otra->fresh()->total_final);
        $this->assertEquals(0, $otra->fresh()->saldo_pendiente);
    }
}
