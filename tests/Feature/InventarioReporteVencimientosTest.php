<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\InventarioProductos\Models\Lote;
use App\Modulos\Reportes\Http\Controllers\Web\ReporteWebController;
use Carbon\Carbon;
use Illuminate\Database\Schema\Blueprint;
use Illuminate\Http\Request;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Mockery;
use Tests\TestCase;

class InventarioReporteVencimientosTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config(['database.default' => 'sqlite', 'database.connections.sqlite.database' => ':memory:']);
        DB::purge('sqlite');
    }

    public function test_exportacion_incluye_saldos_decimales_y_productos_sin_movimientos(): void
    {
        Schema::create('productos', function (Blueprint $t) {
            $t->id('id_producto'); $t->string('nombre'); $t->string('tipo'); $t->string('categoria');
            $t->decimal('precio_venta', 10, 2); $t->decimal('stock_minimo', 10, 2); $t->string('estado');
        });
        Schema::create('movimiento_inventarios', function (Blueprint $t) {
            $t->id('id_movimiento'); $t->integer('id_producto'); $t->decimal('cantidad', 10, 2);
        });
        DB::table('productos')->insert([
            ['id_producto' => 1, 'nombre' => 'Producto A', 'tipo' => 'INSUMO', 'categoria' => 'A', 'precio_venta' => 10, 'stock_minimo' => 2, 'estado' => 'ACTIVO'],
            ['id_producto' => 2, 'nombre' => 'Producto B', 'tipo' => 'INSUMO', 'categoria' => 'A', 'precio_venta' => 10, 'stock_minimo' => 2, 'estado' => 'ACTIVO'],
            ['id_producto' => 3, 'nombre' => 'Producto C', 'tipo' => 'INSUMO', 'categoria' => 'A', 'precio_venta' => 10, 'stock_minimo' => 2, 'estado' => 'ACTIVO'],
            ['id_producto' => 4, 'nombre' => 'Inactivo', 'tipo' => 'INSUMO', 'categoria' => 'A', 'precio_venta' => 10, 'stock_minimo' => 2, 'estado' => 'INACTIVO'],
        ]);
        DB::table('movimiento_inventarios')->insert([
            ['id_producto' => 1, 'cantidad' => 10], ['id_producto' => 1, 'cantidad' => -7],
            ['id_producto' => 3, 'cantidad' => 1.25], ['id_producto' => 3, 'cantidad' => -0.5],
        ]);
        $usuario = Mockery::mock(Usuario::class)->makePartial();
        $usuario->shouldReceive('canAccessModule')->with('reportes')->andReturn(true);
        Auth::shouldReceive('user')->andReturn($usuario);
        $response = app(ReporteWebController::class)->exportar(Request::create('/', 'GET'), 'inventario');
        ob_start();
        $response->sendContent();
        $csv = ob_get_clean();
        $rows = array_map('str_getcsv', explode("\n", trim(preg_replace('/^\xEF\xBB\xBF/', '', $csv))));
        $this->assertSame('Existencia Actual', end($rows[0]));
        $this->assertEquals(3, $rows[1][6]);
        $this->assertEquals(0, $rows[2][6]);
        $this->assertEquals(0.75, $rows[3][6]);
        $this->assertCount(4, $rows);
    }

    public function test_limites_de_fecha_distinguen_vencido_y_proximo_a_vencer(): void
    {
        Schema::create('lotes', function (Blueprint $t) {
            $t->id('id_lote'); $t->date('fecha_vencimiento')->nullable(); $t->string('estado');
        });
        $hoy = Carbon::parse('2026-10-31');
        DB::table('lotes')->insert([
            ['id_lote' => 1, 'fecha_vencimiento' => '2026-10-30', 'estado' => 'ACTIVO'],
            ['id_lote' => 2, 'fecha_vencimiento' => '2026-10-31', 'estado' => 'ACTIVO'],
            ['id_lote' => 3, 'fecha_vencimiento' => '2026-11-30', 'estado' => 'ACTIVO'],
            ['id_lote' => 4, 'fecha_vencimiento' => '2026-12-01', 'estado' => 'ACTIVO'],
            ['id_lote' => 5, 'fecha_vencimiento' => '2026-10-31', 'estado' => 'INACTIVO'],
        ]);
        $lotes = Lote::conAlertaVencimiento($hoy)->orderBy('id_lote')->get();
        $this->assertSame([1, 2, 3], $lotes->pluck('id_lote')->all());
        $this->assertSame(['VENCIDO', 'POR_VENCER', 'POR_VENCER'], $lotes->map(fn ($lote) => $lote->clasificacionVencimiento($hoy))->all());
        $this->assertNull(Lote::find(4)->clasificacionVencimiento($hoy));
    }
}
