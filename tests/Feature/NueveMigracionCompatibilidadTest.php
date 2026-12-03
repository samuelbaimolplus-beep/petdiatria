<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\ComprasProveedores\Models\Proveedor;
use App\Modulos\InventarioProductos\Models\Lote;
use App\Modulos\InventarioProductos\Models\MovimientoInventario;
use App\Modulos\InventarioProductos\Models\Producto;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Artisan;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Schema;
use Tests\TestCase;

class NueveMigracionCompatibilidadTest extends TestCase
{
    use RefreshDatabase;

    private function retrocederInventario(): void
    {
        $pasos = DB::table('migrations')->where('migration', '>=', '2026_11_02_000000_completar_catalogos_inventario')->count();
        $this->assertSame(0, Artisan::call('migrate:rollback', ['--step' => $pasos, '--force' => true]));
    }

    public function test_migracion_clasifica_solo_evidencia_y_preserva_conflictos_historicos(): void
    {
        $this->retrocederInventario();
        $u = Usuario::factory()->create();
        $p = Producto::create(['nombre' => 'Médico vendido histórico', 'tipo' => 'MEDICAMENTO', 'categoria' => 'VETERINARIA', 'unidad_medida' => 'ML', 'precio_venta' => 15, 'estado' => 'ACTIVO']);
        $otro = Producto::create(['nombre' => 'Sin evidencia', 'tipo' => 'ACCESORIO', 'unidad_medida' => 'UNIDAD', 'estado' => 'ACTIVO']);
        $venta = DB::table('ventas')->insertGetId(['id_usuario' => $u->id_usuario, 'estado' => 'COMPLETADA', 'total' => 15], 'id_venta');
        DB::table('detalle_ventas')->insert(['id_venta' => $venta, 'id_producto' => $p->id_producto, 'cantidad' => 1, 'precio_unitario' => 15]);
        $m = MovimientoInventario::create(['id_producto' => $p->id_producto, 'id_usuario' => $u->id_usuario, 'tipo_movimiento' => 'SALIDA', 'cantidad' => '-1.25', 'motivo' => 'HISTORICO']);
        $pr = Proveedor::create(['nombre' => 'Uno', 'nit' => '12-345']);
        $pr2 = Proveedor::create(['nombre' => 'Dos', 'nit' => '123 45']);
        $pr3 = Proveedor::create(['nombre' => 'Único', 'nit' => '987-65']);
        $l = Lote::create(['id_producto' => $p->id_producto, 'numero_lote' => ' loteA ', 'estado' => 'ACTIVO']);
        $l2 = Lote::create(['id_producto' => $p->id_producto, 'numero_lote' => 'LOTEA', 'estado' => 'ACTIVO']);
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertSame('AMBOS', $p->fresh()->uso_catalogo);
        $this->assertNull($p->fresh()->precio_compra);
        $this->assertNull($otro->fresh()->uso_catalogo);
        $this->assertEquals('-1.25', $m->fresh()->cantidad);
        $this->assertDatabaseCount('movimiento_inventarios', 1);
        $this->assertNull($pr->fresh()->nit_normalizado);
        $this->assertNull($pr2->fresh()->nit_normalizado);
        $this->assertSame('98765', $pr3->fresh()->nit_normalizado);
        $this->assertNull($l->fresh()->numero_normalizado);
        $this->assertNull($l2->fresh()->numero_normalizado);
        $this->assertDatabaseCount('lotes', 2);
    }

    public function test_rollback_y_reaplicacion_son_validos_sin_datos_ficticios_inventados(): void
    {
        $this->retrocederInventario();
        $this->assertFalse(Schema::hasTable('operaciones_inventario'));
        $this->assertFalse(Schema::hasColumn('productos', 'uso_catalogo'));
        $this->assertSame(0, Artisan::call('migrate', ['--force' => true]));
        $this->assertTrue(Schema::hasTable('operaciones_inventario'));
        $this->assertDatabaseCount('movimiento_inventarios', 0);
    }
}
