<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\CajaPagos\Models\MetodoPago;
use App\Modulos\CajaPagos\Services\CierrePeriodo;
use App\Modulos\ComprasProveedores\Models\Proveedor;
use App\Modulos\ComprasProveedores\Services\RegistrarCompra;
use App\Modulos\GestionClinica\Models\AtencionVeterinaria;
use App\Modulos\InventarioProductos\Models\Lote;
use App\Modulos\InventarioProductos\Models\MovimientoInventario;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\InventarioProductos\Services\Existencias;
use App\Modulos\InventarioProductos\Services\MovimientosInventario;
use App\Modulos\InventarioProductos\Services\VentaInventario;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Symfony\Component\Process\Process;
use Tests\TestCase;

class NueveConcurrenciaPostgresTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        if (! extension_loaded('pdo_pgsql')) {
            $this->markTestSkipped('Requiere PHP con pdo_pgsql.');
        }
        $base = getenv('TEST_PG_DATABASE');
        if (! is_string($base) || ! str_starts_with($base, 'petdiatria_revision11_')) {
            $this->markTestSkipped('Requiere una base desechable con prefijo petdiatria_revision11_.');
        }
        config(['database.default' => 'pgsql', 'database.connections.pgsql.host' => getenv('TEST_PG_HOST') ?: '127.0.0.1', 'database.connections.pgsql.port' => getenv('TEST_PG_PORT') ?: 55439, 'database.connections.pgsql.database' => $base, 'database.connections.pgsql.username' => getenv('TEST_PG_USER') ?: 'revision11', 'database.connections.pgsql.password' => getenv('TEST_PG_PASSWORD') ?: '']);
        DB::purge('pgsql');
        Artisan::call('migrate:fresh', ['--force' => true]);
    }

    private function usuario(): Usuario
    {
        $u = Usuario::factory()->create();
        foreach (['ADMIN', 'VETERINARIO'] as $n) {
            $r = Rol::firstOrCreate(['nombre' => $n], ['estado' => 'ACTIVO']);
            $u->roles()->attach($r->id_rol);
        }

        return $u;
    }

    private function producto(): Producto
    {
        return Producto::create(['nombre' => 'Concurrencia ficticia', 'tipo' => 'INSUMO', 'categoria' => 'CLINICA', 'uso_catalogo' => 'AMBOS', 'unidad_medida' => 'UNIDAD', 'precio_venta' => '15.00', 'precio_compra' => '5.50', 'stock_minimo' => 0, 'estado' => 'ACTIVO', 'control_lotes' => false]);
    }

    private function entrada(Producto $p, Usuario $u, ?Lote $l = null): void
    {
        MovimientoInventario::create(['id_producto' => $p->id_producto, 'id_usuario' => $u->id_usuario, 'id_lote' => $l?->id_lote, 'cantidad' => 1, 'tipo_movimiento' => 'ENTRADA', 'motivo' => 'INICIAL', 'fecha_hora' => now()]);
    }

    private function venta(Producto $p, Usuario $u): array
    {
        $m = MetodoPago::firstOrCreate(['nombre' => 'EFECTIVO'], ['estado' => 'ACTIVO']);

        return ['usuario' => $u->id_usuario, 'id_metodo_pago' => $m->id_metodo_pago, 'clave_operacion' => (string) Str::uuid(), 'items' => [['id_producto' => $p->id_producto, 'cantidad' => 1]]];
    }

    private function pareja(string $a, array $da, string $b, array $db, string $tabla, int $id, string $pk): array
    {
        $c = config('database.connections.pgsql');
        $env = ['APP_ENV' => 'testing', 'APP_KEY' => config('app.key'), 'DB_CONNECTION' => 'pgsql', 'DB_HOST' => $c['host'], 'DB_PORT' => (string) $c['port'], 'DB_DATABASE' => $c['database'], 'DB_USERNAME' => $c['username'], 'DB_PASSWORD' => $c['password'], 'SESSION_DRIVER' => 'array', 'CACHE_STORE' => 'array'];
        DB::beginTransaction();
        DB::table($tabla)->where($pk, $id)->lockForUpdate()->first();
        $procesos = [];
        try {
            foreach ([[$a, $da], [$b, $db]] as [$tipo,$datos]) {
                $p = new Process([PHP_BINARY, base_path('tests/Support/InventarioConcurrentWorker.php'), $tipo, json_encode($datos)], base_path(), $env, null, 25);
                $p->start();
                $procesos[] = $p;
            }
            $limite = microtime(true) + 8;
            while (microtime(true) < $limite && count(array_filter($procesos, fn ($p) => str_contains($p->getOutput(), 'READY'))) < 2) {
                usleep(10000);
            }
            $this->assertSame(2, count(array_filter($procesos, fn ($p) => str_contains($p->getOutput(), 'READY'))), 'Ambos procesos deben llegar a la barrera.');
            DB::commit();
            $resultados = [];
            foreach ($procesos as $p) {
                $p->wait();
                $this->assertTrue($p->isSuccessful(), $p->getErrorOutput());
                $lineas = explode("\n", trim($p->getOutput()));
                $resultados[] = json_decode(end($lineas), true, 512, JSON_THROW_ON_ERROR);
            }

            return $resultados;
        } finally {
            if (DB::transactionLevel()) {
                DB::rollBack();
            }foreach ($procesos as $p) {
                if ($p->isRunning()) {
                    $p->stop();
                }
            }
        }
    }

    public function test_dos_ventas_solo_una_puede_usar_la_ultima_unidad(): void
    {
        $u = $this->usuario();
        $v = $this->usuario();
        $p = $this->producto();
        $this->entrada($p, $u);
        $r = $this->pareja('venta', $this->venta($p, $u), 'venta', $this->venta($p, $v), 'productos', $p->id_producto, 'id_producto');
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'])));
        $this->assertSame(0, Existencias::saldo($p));
        $this->assertSame(1, DB::table('ventas')->count());
        $this->assertSame(1, DB::table('pagos')->count());
    }

    public function test_venta_y_consumo_comparten_una_existencia(): void
    {
        $u = $this->usuario();
        $v = $this->usuario();
        $p = $this->producto();
        $this->entrada($p, $u);
        $a = Atencion::factory()->create(['id_cita' => null, 'estado' => 'EN_CURSO', 'total_final' => 100]);
        AtencionVeterinaria::create(['id_atencion' => $a->id_atencion]);
        $d = ['usuario' => $v->id_usuario, 'id_atencion' => $a->id_atencion, 'id_producto' => $p->id_producto, 'cantidad' => 1, 'clave_operacion' => (string) Str::uuid()];
        $r = $this->pareja('venta', $this->venta($p, $u), 'consumo', $d, 'productos', $p->id_producto, 'id_producto');
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'])));
        $this->assertSame(0, Existencias::saldo($p));
        $this->assertSame(1, DB::table('ventas')->count() + DB::table('uso_producto_atencions')->count());
        $this->assertEquals(100, $a->fresh()->total_final);
    }

    public function test_dos_salidas_del_mismo_lote_no_sobreaplican(): void
    {
        $u = $this->usuario();
        $v = $this->usuario();
        $p = $this->producto();
        $p->update(['control_lotes' => true]);
        $l = Lote::create(['id_producto' => $p->id_producto, 'numero_lote' => 'L', 'numero_normalizado' => 'L', 'fecha_vencimiento' => today()->addMonth(), 'estado' => 'ACTIVO']);
        $this->entrada($p, $u, $l);
        $d = ['id_producto' => $p->id_producto, 'id_lote' => $l->id_lote, 'tipo_movimiento' => 'SALIDA', 'cantidad' => 1, 'motivo' => 'AJUSTE', 'justificacion' => 'Ajuste simultáneo ficticio'];
        $r = $this->pareja('movimiento', $d + ['usuario' => $u->id_usuario], 'movimiento', $d + ['usuario' => $v->id_usuario], 'productos', $p->id_producto, 'id_producto');
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'])));
        $this->assertSame(0, Existencias::saldo($p, $l->id_lote));
    }

    public function test_compra_repetida_simultanea_crea_un_documento(): void
    {
        $u = $this->usuario();
        $p = $this->producto();
        $pr = Proveedor::create(['nombre' => 'Compra', 'estado' => 'ACTIVO']);
        $d = ['usuario' => $u->id_usuario, 'id_proveedor' => $pr->id_proveedor, 'fecha' => today()->toDateString(), 'clave_operacion' => (string) Str::uuid(), 'items' => [['id_producto' => $p->id_producto, 'cantidad' => '1.25', 'precio_unitario' => '2.00']]];
        $this->pareja('compra', $d, 'compra', $d, 'productos', $p->id_producto, 'id_producto');
        $this->assertSame(1, DB::table('compras')->count());
        $this->assertSame(1, DB::table('detalle_compras')->count());
        $this->assertSame(125, Existencias::saldo($p));
    }

    public function test_altas_simultaneas_de_lote_reutilizan_identidad(): void
    {
        $u = $this->usuario();
        $v = $this->usuario();
        $p = $this->producto();
        $d = ['id_producto' => $p->id_producto, 'numero_lote' => 'LOT', 'fecha_vencimiento' => today()->addMonth()->toDateString(), 'estado' => 'ACTIVO'];
        $this->pareja('lote', $d + ['usuario' => $u->id_usuario], 'lote', $d + ['usuario' => $v->id_usuario], 'productos', $p->id_producto, 'id_producto');
        $this->assertSame(1, DB::table('lotes')->count());
        $this->assertSame(0, Existencias::saldo($p));
    }

    public function test_nit_simultaneo_normalizado_no_crea_duplicado(): void
    {
        $u = $this->usuario();
        $v = $this->usuario();
        $r = $this->pareja('proveedor', ['usuario' => $u->id_usuario, 'nombre' => 'Proveedor uno', 'nit' => '12-345'], 'proveedor', ['usuario' => $v->id_usuario, 'nombre' => 'Proveedor dos', 'nit' => '123 45'], 'control_caja', 1, 'id');
        $this->assertSame(1, count(array_filter($r, fn ($x) => $x['ok'])));
        $this->assertSame(1, DB::table('proveedores')->count());
    }

    public function test_desactivar_producto_compite_con_venta_sin_estado_parcial(): void
    {
        $u = $this->usuario();
        $v = $this->usuario();
        $p = $this->producto();
        $this->entrada($p, $u);
        $this->pareja('venta', $this->venta($p, $u), 'producto_inactivo', ['usuario' => $v->id_usuario, 'id_producto' => $p->id_producto], 'productos', $p->id_producto, 'id_producto');
        $this->assertSame('INACTIVO', $p->fresh()->estado);
        $ventas = DB::table('ventas')->count();
        $this->assertSame($ventas, DB::table('pagos')->count());
        $this->assertSame(100 * (1 - $ventas), Existencias::saldo($p));
    }

    public function test_desactivar_proveedor_compite_con_compra_sin_estado_parcial(): void
    {
        $u = $this->usuario();
        $v = $this->usuario();
        $p = $this->producto();
        $pr = Proveedor::create(['nombre' => 'Proveedor', 'estado' => 'ACTIVO']);
        $d = ['usuario' => $u->id_usuario, 'id_proveedor' => $pr->id_proveedor, 'fecha' => today()->toDateString(), 'items' => [['id_producto' => $p->id_producto, 'cantidad' => 1, 'precio_unitario' => 2]]];
        $this->pareja('compra', $d, 'proveedor_inactivo', ['usuario' => $v->id_usuario, 'id_proveedor' => $pr->id_proveedor], 'proveedores', $pr->id_proveedor, 'id_proveedor');
        $this->assertSame('INACTIVO', $pr->fresh()->estado);
        $this->assertSame(DB::table('compras')->count(), DB::table('detalle_compras')->count());
        $this->assertSame(100 * DB::table('compras')->count(), Existencias::saldo($p));
    }

    public function test_venta_con_cierre_respeta_intervalo_y_documentos(): void
    {
        $u = $this->usuario();
        $v = $this->usuario();
        $p = $this->producto();
        $this->entrada($p, $u);
        $this->actingAs($u);
        $m = MetodoPago::create(['nombre' => 'EFECTIVO', 'estado' => 'ACTIVO']);
        $a = Atencion::factory()->create(['id_cita' => null, 'total_final' => 10]);
        $this->post('/caja/cobro', ['id_atencion' => $a->id_atencion, 'id_metodo_pago' => $m->id_metodo_pago, 'monto' => 10])->assertRedirect();
        DB::table('pagos')->update(['fecha_hora' => now()->subHour()]);
        $d = ['usuario' => $u->id_usuario, 'desde' => now()->subHours(2)->toDateTimeString(), 'hasta' => now()->toDateTimeString(), 'efectivo_contado' => '10.00'];
        $d['huella'] = app(CierrePeriodo::class)->resumen($d)['huella'];
        $r = $this->pareja('cierre', $d, 'venta', $this->venta($p, $v), 'control_caja', 1, 'id');
        $this->assertTrue($r[0]['ok']);
        $this->assertTrue($r[1]['ok']);
        $this->assertSame(1, DB::table('cierre_cajas')->count());
        $this->assertSame(1, DB::table('pagos')->whereNotNull('id_cierre')->count());
        $this->assertSame(1, DB::table('pagos')->whereNull('id_cierre')->count());
    }

    public function test_migracion_retira_solo_triggers_conocidos_y_no_duplica_stock(): void
    {
        $m = require database_path('migrations/2026_11_02_000000_completar_catalogos_inventario.php');
        $m->down();
        DB::unprepared("CREATE OR REPLACE FUNCTION revision_stock_demo() RETURNS TRIGGER LANGUAGE plpgsql AS $$ BEGIN INSERT INTO movimiento_inventarios(id_producto,id_usuario,id_detalle_compra,tipo_movimiento,cantidad,motivo) VALUES(NEW.id_producto,1,NEW.id_detalle_compra,'ENTRADA',NEW.cantidad,'TRIGGER_DEMO'); RETURN NEW; END; $$; CREATE TRIGGER tr_agregar_inventario_compra AFTER INSERT ON detalle_compras FOR EACH ROW EXECUTE FUNCTION revision_stock_demo();");
        DB::unprepared("CREATE OR REPLACE FUNCTION revision_stock_venta_demo() RETURNS TRIGGER LANGUAGE plpgsql AS $$ BEGIN INSERT INTO movimiento_inventarios(id_producto,id_usuario,id_detalle_venta,tipo_movimiento,cantidad,motivo) VALUES(NEW.id_producto,1,NEW.id_detalle_venta,'SALIDA',-NEW.cantidad,'TRIGGER_DEMO'); RETURN NEW; END; $$; CREATE TRIGGER tr_actualizar_stock_venta AFTER INSERT ON detalle_ventas FOR EACH ROW EXECUTE FUNCTION revision_stock_venta_demo();");
        DB::unprepared("CREATE OR REPLACE FUNCTION revision_stock_uso_demo() RETURNS TRIGGER LANGUAGE plpgsql AS $$ BEGIN INSERT INTO movimiento_inventarios(id_producto,id_usuario,id_uso,tipo_movimiento,cantidad,motivo) VALUES(NEW.id_producto,1,NEW.id_uso,'SALIDA',-NEW.cantidad,'TRIGGER_DEMO'); RETURN NEW; END; $$; CREATE TRIGGER tr_descontar_inventario_atencion AFTER INSERT ON uso_producto_atencions FOR EACH ROW EXECUTE FUNCTION revision_stock_uso_demo();");
        $m->up();
        $this->assertCount(0, DB::select("SELECT 1 FROM pg_trigger WHERE tgname IN ('tr_agregar_inventario_compra','tr_actualizar_stock_venta','tr_descontar_inventario_atencion')"));
        $u = $this->usuario();
        $this->actingAs($u);
        $p = $this->producto();
        $pr = Proveedor::create(['nombre' => 'Proveedor', 'estado' => 'ACTIVO']);
        app(RegistrarCompra::class)->confirmar(['id_proveedor' => $pr->id_proveedor, 'fecha' => today()->toDateString(), 'items' => [['id_producto' => $p->id_producto, 'cantidad' => 3, 'precio_unitario' => 2]]]);
        app(VentaInventario::class)->confirmar($this->venta($p, $u));
        $a = Atencion::factory()->create(['id_cita' => null, 'estado' => 'EN_CURSO', 'total_final' => 100]);
        AtencionVeterinaria::create(['id_atencion' => $a->id_atencion]);
        app(MovimientosInventario::class)->consumir(['id_atencion' => $a->id_atencion, 'id_producto' => $p->id_producto, 'cantidad' => 1]);
        $this->assertSame(100, Existencias::saldo($p));
        $this->assertSame(3, DB::table('movimiento_inventarios')->count());
    }

    public function test_migracion_rechaza_automatismo_desconocido(): void
    {
        $m = require database_path('migrations/2026_11_02_000000_completar_catalogos_inventario.php');
        $m->down();
        DB::unprepared('CREATE OR REPLACE FUNCTION revision_stock_desconocido() RETURNS TRIGGER LANGUAGE plpgsql AS $$ BEGIN PERFORM count(*) FROM movimiento_inventarios; RETURN NEW; END; $$; CREATE TRIGGER tr_actualizar_stock_venta AFTER INSERT ON productos FOR EACH ROW EXECUTE FUNCTION revision_stock_desconocido();');
        $this->expectException(\RuntimeException::class);
        $this->expectExceptionMessage('tr_actualizar_stock_venta');
        $m->up();
    }
}
