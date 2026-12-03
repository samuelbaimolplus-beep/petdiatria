<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Permiso;
use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Models\DetalleCita;
use App\Modulos\CajaPagos\Models\MetodoPago;
use App\Modulos\ClientesMascotas\Models\Especie;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ComprasProveedores\Models\Proveedor;
use App\Modulos\ComprasProveedores\Models\Compra;
use App\Modulos\GestionClinica\Models\AtencionVeterinaria;
use App\Modulos\InventarioProductos\Models\Lote;
use App\Modulos\InventarioProductos\Models\MovimientoInventario;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\InventarioProductos\Services\Existencias;
use App\Modulos\ServiciosEspeciales\Models\Paquete;
use App\Modulos\ServiciosEspeciales\Models\Suscripcion;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Tests\TestCase;

class NueveCasosInventarioTest extends TestCase
{
    use RefreshDatabase;

    private function ingresar(string $rol = 'ADMIN'): Usuario
    {
        $u = Usuario::factory()->create();
        $r = Rol::firstOrCreate(['nombre' => $rol], ['estado' => 'ACTIVO']);
        $u->roles()->attach($r->id_rol);
        $this->withSession(['auth_password_hash' => $u->password_hash])->actingAs($u);

        return $u;
    }

    private function producto(array $datos = []): Producto
    {
        return Producto::create(array_merge(['nombre' => 'Producto ficticio', 'tipo' => 'INSUMO', 'categoria' => 'CLINICA', 'uso_catalogo' => 'AMBOS', 'unidad_medida' => 'UNIDAD', 'precio_venta' => '15.00', 'precio_compra' => '5.50', 'stock_minimo' => '2.00', 'estado' => 'ACTIVO', 'control_lotes' => false], $datos));
    }

    private function entrada(Producto $p, string $cantidad = '10.00', ?Lote $l = null): void
    {
        MovimientoInventario::create(['id_producto' => $p->id_producto, 'id_lote' => $l?->id_lote, 'id_usuario' => auth()->id(), 'fecha_hora' => now(), 'tipo_movimiento' => 'ENTRADA', 'cantidad' => $cantidad, 'motivo' => 'INICIAL']);
    }

    private function lote(Producto $p, array $d = []): Lote
    {
        return Lote::create(array_merge(['id_producto' => $p->id_producto, 'numero_lote' => 'LOT-DEMO', 'numero_normalizado' => 'LOT-DEMO', 'fecha_vencimiento' => today()->addDays(60)->toDateString(), 'estado' => 'ACTIVO'], $d));
    }

    private function atencion(): Atencion
    {
        $a = Atencion::factory()->create(['id_cita' => null, 'estado' => 'EN_CURSO', 'total_final' => '100.00']);
        AtencionVeterinaria::create(['id_atencion' => $a->id_atencion, 'motivo_consulta' => 'Prueba de inventario']);

        return $a;
    }

    private function clave(): string
    {
        return (string) Str::uuid();
    }

    public function test_menu_y_pantallas_de_los_nueve_casos_son_accesibles(): void
    {
        $this->ingresar();
        $p = $this->producto();
        $l = $this->lote($p);
        foreach (['/inventario', '/inventario/productos/crear', '/inventario/productos/'.$p->id_producto, '/inventario/movimientos', '/inventario/lotes', '/inventario/lotes/'.$l->id_lote, '/petshop', '/petshop/crear', '/petshop/productos/'.$p->id_producto, '/petshop/movimientos', '/compras', '/compras/crear', '/compras/proveedores', '/servicios', '/servicios/crear', '/paquetes', '/paquetes/crear'] as $ruta) {
            $this->get($ruta)->assertOk();
        }
        $this->get('/dashboard')->assertSee('Medicamentos e insumos')->assertSee('Productos del Pet Shop')->assertSee('Proveedores');
    }

    public function test_accesos_contextuales_conservan_el_producto_y_el_proveedor(): void
    {
        $this->ingresar();
        $producto = $this->producto();
        $proveedor = Proveedor::factory()->create(['estado' => 'ACTIVO', 'nit' => null]);

        $this->get(route('inventario.productos.show', $producto->id_producto))
            ->assertOk()
            ->assertSee(route('inventario.movimientos', ['id_producto' => $producto->id_producto]).'#registrar-movimiento');
        $this->get(route('compras.proveedores'))
            ->assertOk()
            ->assertSee(route('compras.create', ['id_proveedor' => $proveedor->id_proveedor]));
        $this->get(route('compras.create', ['id_proveedor' => $proveedor->id_proveedor]))
            ->assertOk()
            ->assertSee('value="'.$proveedor->id_proveedor.'" selected', false);
        $this->get(route('petshop.ventas'))
            ->assertOk()
            ->assertSee(route('petshop.index', ['venta' => 1]));

        $this->ingresar('RECEPCION');
        $this->get(route('petshop.productos.show', $producto->id_producto))
            ->assertOk()
            ->assertDontSee('Registrar ajuste o baja');
    }

    public function test_cu12_producto_medico_guarda_lote_y_apertura_una_vez(): void
    {
        $this->ingresar();
        $d = ['nombre' => 'Medicamento demo', 'tipo' => 'MEDICAMENTO', 'categoria' => 'VETERINARIA', 'uso_catalogo' => 'MEDICO', 'unidad_medida' => 'ML', 'precio_venta' => '10.00', 'stock_minimo' => '2.00', 'stock_inicial' => '5.25', 'lote_numero' => 'L-01', 'lote_vencimiento' => today()->addYear()->toDateString(), 'principio_activo' => 'Principio ficticio', 'clave_operacion' => $this->clave()];
        $this->post('/inventario/productos', $d)->assertSessionHasNoErrors()->assertRedirect();
        $this->post('/inventario/productos', $d)->assertSessionHasNoErrors();
        $p = Producto::where('nombre', 'Medicamento demo')->sole();
        $this->assertTrue((bool) $p->control_lotes);
        $this->assertSame(525, Existencias::saldo($p));
        $this->assertSame(1, $p->movimientoInventarios()->count());
        $this->get('/inventario/productos/'.$p->id_producto)->assertOk()->assertSee('Principio ficticio')->assertSee('L-01');
    }

    public function test_cu12_error_de_lote_revierte_producto_y_stock(): void
    {
        $this->ingresar();
        $this->post('/inventario/productos', ['nombre' => 'Sin lote', 'tipo' => 'MEDICAMENTO', 'categoria' => 'VETERINARIA', 'uso_catalogo' => 'MEDICO', 'unidad_medida' => 'ML', 'precio_venta' => '2.00', 'stock_minimo' => 0, 'stock_inicial' => 4])->assertSessionHasErrors();
        $this->assertDatabaseMissing('productos', ['nombre' => 'Sin lote']);
        $this->assertDatabaseCount('movimiento_inventarios', 0);
    }

    public function test_cu12_no_se_edita_unidad_stock_ni_borra_historia_medica(): void
    {
        $this->ingresar();
        $p = $this->producto();
        $this->entrada($p);
        $this->put('/inventario/productos/'.$p->id_producto, ['unidad_medida' => 'OTRA'])->assertSessionHasErrors('unidad_medida');
        $this->put('/inventario/productos/'.$p->id_producto, ['stock_inicial' => 2])->assertSessionHasErrors('stock_inicial');
        $this->put('/inventario/productos/'.$p->id_producto, ['marca' => 'Marca corregida'])->assertSessionHasNoErrors();
        $this->assertSame(1000, Existencias::saldo($p));
    }

    public function test_cu19_catalogos_separan_destino_y_no_filtran_por_tener_movimientos(): void
    {
        $this->ingresar();
        $med = $this->producto(['nombre' => 'Exclusivo médico', 'uso_catalogo' => 'MEDICO']);
        $agotado = $this->producto(['nombre' => 'Agotado tienda', 'uso_catalogo' => 'PETSHOP']);
        $this->entrada($agotado, '1.00');
        $this->entrada($agotado, '-1.00');
        $this->get('/petshop')->assertOk()->assertDontSee('Exclusivo médico');
        $this->get('/petshop?solo_con_stock=1')->assertOk()->assertDontSee('Agotado tienda');
        $this->get('/inventario?buscar=Exclusivo')->assertOk()->assertSee('Exclusivo médico');
    }

    public function test_cu19_precio_compra_y_consulta_recepcion_sin_edicion(): void
    {
        $this->ingresar();
        $d = ['nombre' => 'Tienda nueva', 'tipo' => 'PETSHOP', 'uso_catalogo' => 'PETSHOP', 'categoria' => 'ALIMENTOS', 'unidad_medida' => 'BOLSA', 'precio_venta' => '20.00', 'precio_compra' => '11.25', 'stock_minimo' => 0, 'stock_inicial' => '2.00'];
        $this->post('/petshop', $d)->assertSessionHasNoErrors();
        $p = Producto::where('nombre', 'Tienda nueva')->sole();
        $this->assertEquals('11.25', $p->precio_compra);
        $this->ingresar('RECEPCION');
        $this->get('/petshop/productos/'.$p->id_producto)->assertOk()->assertDontSee('11.25');
        $this->put('/petshop/'.$p->id_producto, ['nombre' => 'Prohibido'])->assertForbidden();
        $this->get('/petshop/crear')->assertForbidden();
        $this->getJson('/api/v1/productos?ambito=petshop')->assertOk()->assertJsonMissingPath('data.0.precio_compra');
    }

    public function test_cu19_rechaza_precio_negativo_y_producto_inactivo_en_venta(): void
    {
        $this->ingresar();
        $p = $this->producto(['estado' => 'INACTIVO']);
        $this->entrada($p);
        $m = MetodoPago::create(['nombre' => 'EFECTIVO', 'estado' => 'ACTIVO']);
        $this->post('/petshop/venta', ['id_metodo_pago' => $m->id_metodo_pago, 'items' => [['id_producto' => $p->id_producto, 'cantidad' => 1]]])->assertSessionHasErrors();
        $this->assertDatabaseCount('ventas', 0);
        $this->assertDatabaseCount('pagos', 0);
        $this->put('/petshop/'.$p->id_producto, ['precio_compra' => '-1'])->assertSessionHasErrors('precio_compra');
    }

    public function test_cu23_nit_normalizado_unico_y_proveedor_se_desactiva_sin_perder_historia(): void
    {
        $this->ingresar();
        $this->post('/compras/proveedores', ['nombre' => 'Proveedor Demo', 'nit' => '12-34 5', 'tipo_productos' => 'Medicamentos'])->assertSessionHasNoErrors();
        $p = Proveedor::sole();
        $this->post('/compras/proveedores', ['nombre' => 'Otro', 'nit' => '12345'])->assertSessionHasErrors('nit');
        $this->put('/compras/proveedores/'.$p->id_proveedor, ['nit' => '12 345', 'estado' => 'INACTIVO'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('proveedores', ['id_proveedor' => $p->id_proveedor, 'estado' => 'INACTIVO', 'tipo_productos' => 'Medicamentos']);
        $this->get('/compras/proveedores?search=123')->assertOk()->assertSee('Proveedor Demo');
        $this->deleteJson('/api/v1/proveedores/'.$p->id_proveedor)->assertForbidden();
    }

    public function test_cu24_compra_reutiliza_lote_totales_exactos_y_reintento_no_duplica(): void
    {
        $this->ingresar();
        $p = $this->producto(['control_lotes' => true]);
        $prov = Proveedor::create(['nombre' => 'Demo', 'estado' => 'ACTIVO']);
        $d = ['id_proveedor' => $prov->id_proveedor, 'fecha' => today()->toDateString(), 'clave_operacion' => $this->clave(), 'items' => [['id_producto' => $p->id_producto, 'cantidad' => '1.25', 'precio_unitario' => '2.50', 'lote' => 'L1', 'fecha_vencimiento' => today()->addMonth()->toDateString()], ['id_producto' => $p->id_producto, 'cantidad' => '2.00', 'precio_unitario' => '3.00', 'lote' => 'L1', 'fecha_vencimiento' => today()->addMonth()->toDateString()]]];
        $this->post('/compras', $d)->assertSessionHasNoErrors();
        $this->post('/compras', $d)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('compras', 1);
        $this->assertDatabaseCount('lotes', 1);
        $this->assertDatabaseCount('movimiento_inventarios', 2);
        $this->assertSame(325, Existencias::saldo($p));
        $this->assertDatabaseHas('compras', ['total' => '9.13']);
        $this->get('/compras/1')->assertOk()->assertSee('L1');
        $d['items'][0]['cantidad'] = '4.00';
        $this->post('/compras', $d)->assertSessionHasErrors('clave_operacion');
        $this->assertSame(325, Existencias::saldo($p));
    }

    public function test_cu24_una_linea_invalida_revierte_toda_la_compra(): void
    {
        $this->ingresar();
        $p = $this->producto(['control_lotes' => true]);
        $prov = Proveedor::create(['nombre' => 'Demo', 'estado' => 'ACTIVO']);
        $d = ['id_proveedor' => $prov->id_proveedor, 'fecha' => today()->toDateString(), 'items' => [['id_producto' => $p->id_producto, 'cantidad' => 2, 'precio_unitario' => 1, 'lote' => 'OK', 'fecha_vencimiento' => today()->addMonth()->toDateString()], ['id_producto' => $p->id_producto, 'cantidad' => 1, 'precio_unitario' => 1]]];
        $this->post('/compras', $d)->assertSessionHasErrors();
        foreach (['compras', 'detalle_compras', 'movimiento_inventarios', 'lotes', 'operaciones_inventario'] as $t) {
            $this->assertDatabaseCount($t, 0);
        }
        $prov->update(['estado' => 'INACTIVO']);
        $this->post('/compras', $d)->assertSessionHasErrors('id_proveedor');
    }

    public function test_cu24_api_no_modifica_compras_confirmadas_ni_detalles_sueltos(): void
    {
        $this->ingresar();
        $p = $this->producto();
        $prov = Proveedor::create(['nombre' => 'Demo', 'estado' => 'ACTIVO']);
        $this->postJson('/api/v1/compras', ['id_proveedor' => $prov->id_proveedor, 'fecha' => today()->toDateString(), 'clave_operacion' => $this->clave(), 'items' => [['id_producto' => $p->id_producto, 'cantidad' => 2, 'precio_unitario' => 1]]])->assertSuccessful();
        $compraId = Compra::sole()->getKey();
        $this->putJson('/api/v1/compras/'.$compraId, ['total' => 1])->assertForbidden();
        $this->deleteJson('/api/v1/compras/'.$compraId)->assertForbidden();
        $this->postJson('/api/v1/detalle_compras', ['cantidad' => 5])->assertForbidden();
    }

    public function test_cu38_lote_ajeno_conflicto_fecha_y_vencimiento_no_son_utilizables(): void
    {
        $this->ingresar();
        $p = $this->producto(['control_lotes' => true]);
        $otro = $this->producto();
        $l = $this->lote($otro);
        $this->entrada($p);
        $d = ['id_producto' => $p->id_producto, 'id_lote' => $l->id_lote, 'tipo_movimiento' => 'SALIDA', 'cantidad' => 1, 'motivo' => 'AJUSTE', 'justificacion' => 'Prueba'];
        $this->post('/inventario/movimientos', $d)->assertSessionHasErrors();
        $l = $this->lote($p, ['numero_lote' => 'VENCIDO', 'numero_normalizado' => 'VENCIDO', 'fecha_vencimiento' => today()->subDay()->toDateString()]);
        $this->entrada($p, '2.00', $l);
        $this->assertSame(0, Existencias::disponible($p));
        $this->get('/inventario/lotes?vencimiento=VENCIDO')->assertOk()->assertSee('VENCIDO');
        $this->put('/inventario/lotes/'.$l->id_lote, ['id_producto' => $p->id_producto, 'numero_lote' => 'VENCIDO', 'fecha_vencimiento' => $l->fecha_vencimiento, 'estado' => 'INACTIVO', 'justificacion' => 'Baja pendiente'])->assertSessionHasErrors('estado');
        $this->deleteJson('/api/v1/lotes/'.$l->id_lote)->assertForbidden();
    }

    public function test_cu38_regularizacion_conserva_total_y_no_inventa_existencia(): void
    {
        $this->ingresar();
        $p = $this->producto(['control_lotes' => true]);
        $l = $this->lote($p);
        $this->entrada($p, '3.50');
        $this->post('/inventario/regularizar', ['id_producto' => $p->id_producto, 'id_lote' => $l->id_lote, 'cantidad' => '2.25', 'justificacion' => 'Identificación documental ficticia', 'clave_operacion' => $this->clave()])->assertSessionHasNoErrors();
        $this->assertSame(350, Existencias::saldo($p));
        $this->assertSame(225, Existencias::disponible($p));
        $this->assertSame(125, Existencias::saldo($p, null, true));
        $this->assertDatabaseCount('movimiento_inventarios', 3);
    }

    public function test_cu39_venta_varios_lotes_y_reenvio_conservan_recibo_unico(): void
    {
        $this->ingresar();
        $p = $this->producto(['control_lotes' => true]);
        $a = $this->lote($p, ['numero_lote' => 'A', 'numero_normalizado' => 'A']);
        $b = $this->lote($p, ['numero_lote' => 'B', 'numero_normalizado' => 'B', 'fecha_vencimiento' => today()->addDays(70)->toDateString()]);
        $this->entrada($p, '1.00', $a);
        $this->entrada($p, '2.00', $b);
        $m = MetodoPago::create(['nombre' => 'EFECTIVO', 'estado' => 'ACTIVO']);
        $d = ['id_metodo_pago' => $m->id_metodo_pago, 'clave_operacion' => $this->clave(), 'items' => [['id_producto' => $p->id_producto, 'cantidad' => '2.50']]];
        $this->post('/petshop/venta', $d)->assertSessionHasNoErrors();
        $this->post('/petshop/venta', $d)->assertSessionHasNoErrors();
        $this->assertSame(50, Existencias::saldo($p));
        $this->assertSame(0, Existencias::saldo($p, $a->id_lote));
        $this->assertSame(50, Existencias::saldo($p, $b->id_lote));
        $this->assertDatabaseCount('ventas', 1);
        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseCount('movimiento_inventarios', 4);
    }

    public function test_cu39_ventas_acumuladas_sobre_stock_y_metodo_invalido_no_dejan_piezas(): void
    {
        $this->ingresar();
        $p = $this->producto();
        $this->entrada($p, '1.00');
        $m = MetodoPago::create(['nombre' => 'EFECTIVO', 'estado' => 'ACTIVO']);
        $d = ['id_metodo_pago' => $m->id_metodo_pago, 'items' => [['id_producto' => $p->id_producto, 'cantidad' => 1], ['id_producto' => $p->id_producto, 'cantidad' => 1]]];
        $this->post('/petshop/venta', $d)->assertSessionHasErrors();
        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseCount('ventas', 0);
        $this->assertSame(100, Existencias::saldo($p));
        $m->update(['nombre' => 'PAYPAL SANDBOX']);
        $d['items'] = [$d['items'][0]];
        $this->post('/petshop/venta', $d)->assertSessionHasErrors('id_metodo_pago');
    }

    public function test_cu40_consumo_clinico_no_cobra_y_recepcion_no_puede_registrarlo(): void
    {
        $this->ingresar();
        $p = $this->producto();
        $this->entrada($p);
        $a = $this->atencion();
        $d = ['id_producto' => $p->id_producto, 'cantidad' => '1.25', 'clave_operacion' => $this->clave()];
        $this->ingresar('RECEPCION');
        $this->post('/atenciones/'.$a->id_atencion.'/consumos', $d)->assertForbidden();
        $this->ingresar('VETERINARIO');
        $this->post('/atenciones/'.$a->id_atencion.'/consumos', $d)->assertSessionHasNoErrors();
        $this->post('/atenciones/'.$a->id_atencion.'/consumos', $d)->assertSessionHasNoErrors();
        $this->assertSame(875, Existencias::saldo($p));
        $this->assertEquals(100, $a->fresh()->total_final);
        $this->assertDatabaseCount('uso_producto_atencions', 1);
        $this->assertDatabaseCount('pagos', 0);
        $this->get('/atenciones/'.$a->id_atencion)->assertOk()->assertSee('Consumos de inventario');
        $a->update(['estado' => 'FINALIZADA']);
        $d['clave_operacion'] = $this->clave();
        $this->post('/atenciones/'.$a->id_atencion.'/consumos', $d)->assertSessionHasErrors('id_atencion');
    }

    public function test_cu40_ajuste_trazable_api_no_edita_movimiento_ni_falsifica_autoria(): void
    {
        $u = $this->ingresar();
        $p = $this->producto();
        $this->entrada($p);
        $d = ['id_producto' => $p->id_producto, 'tipo_movimiento' => 'SALIDA', 'cantidad' => '-1.25', 'motivo' => 'AJUSTE', 'justificacion' => 'Conteo físico ficticio', 'clave_operacion' => $this->clave(), 'id_usuario' => 999, 'id_detalle_venta' => 999];
        $this->postJson('/api/v1/movimiento_inventarios', $d)->assertSuccessful();
        $m = MovimientoInventario::orderByDesc('id_movimiento')->first();
        $this->assertEquals($u->id_usuario, $m->id_usuario);
        $this->assertNull($m->id_detalle_venta);
        $this->assertSame(875, Existencias::saldo($p));
        $this->putJson('/api/v1/movimiento_inventarios/'.$m->id_movimiento, ['cantidad' => 20])->assertForbidden();
        $this->deleteJson('/api/v1/movimiento_inventarios/'.$m->id_movimiento)->assertForbidden();
    }

    public function test_escenario_integrado_diez_menos_dos_menos_uno_menos_uno_es_seis(): void
    {
        $this->ingresar();
        $p = $this->producto(['control_lotes' => true]);
        $prov = Proveedor::create(['nombre' => 'Integración', 'estado' => 'ACTIVO']);
        $fecha = today()->addMonth()->toDateString();
        $compra = ['id_proveedor' => $prov->id_proveedor, 'fecha' => today()->toDateString(), 'clave_operacion' => $this->clave(), 'items' => [['id_producto' => $p->id_producto, 'cantidad' => 10, 'precio_unitario' => '5.50', 'lote' => 'INTEGRADO', 'fecha_vencimiento' => $fecha]]];
        $this->post('/compras', $compra)->assertSessionHasNoErrors();
        $l = Lote::sole();
        $m = MetodoPago::create(['nombre' => 'EFECTIVO', 'estado' => 'ACTIVO']);
        $venta = ['id_metodo_pago' => $m->id_metodo_pago, 'clave_operacion' => $this->clave(), 'items' => [['id_producto' => $p->id_producto, 'cantidad' => 2]]];
        $this->post('/petshop/venta', $venta)->assertSessionHasNoErrors();
        $a = $this->atencion();
        $this->ingresar('VETERINARIO');
        $consumo = ['id_producto' => $p->id_producto, 'cantidad' => 1, 'clave_operacion' => $this->clave()];
        $this->post('/atenciones/'.$a->id_atencion.'/consumos', $consumo)->assertSessionHasNoErrors();
        $this->post('/atenciones/'.$a->id_atencion.'/consumos', $consumo)->assertSessionHasNoErrors();
        $this->ingresar();
        $baja = ['id_producto' => $p->id_producto, 'id_lote' => $l->id_lote, 'tipo_movimiento' => 'SALIDA', 'cantidad' => 1, 'motivo' => 'BAJA_DANO', 'justificacion' => 'Envase dañado de prueba', 'clave_operacion' => $this->clave()];
        $this->post('/inventario/movimientos', $baja)->assertSessionHasNoErrors();
        $this->post('/inventario/movimientos', $baja)->assertSessionHasNoErrors();
        $this->assertSame(600, Existencias::saldo($p));
        $this->assertSame(600, Existencias::disponible($p));
        $this->assertDatabaseCount('movimiento_inventarios', 4);
        $this->assertEquals(100, $a->fresh()->total_final);
        $this->get('/inventario/productos/'.$p->id_producto)->assertOk()->assertSee('6.00');
        $this->get('/petshop/productos/'.$p->id_producto)->assertOk()->assertSee('6.00');
    }

    public function test_cu20_precio_base_y_duracion_validada_sin_ambiguedad(): void
    {
        $this->ingresar();
        $e = Especie::factory()->create();
        $this->post('/servicios', ['nombre' => 'Servicio demo', 'categoria' => 'VETERINARIA', 'precio_base' => '100.00', 'duracion_minutos_defecto' => 30, 'id_especie_defecto' => $e->id_especie])->assertSessionHasNoErrors();
        $s = Servicio::where('nombre', 'Servicio demo')->sole();
        $r = $s->tiemposEstimados()->sole();
        $this->post('/servicios/'.$s->id_servicio.'/tiempos', ['id_especie' => $e->id_especie, 'duracion_minutos' => 20])->assertSessionHasErrors('peso_min');
        $this->put('/servicios/tiempos/'.$r->id_tiempo_estimado, ['id_especie' => $e->id_especie, 'peso_min' => 0, 'peso_max' => 5, 'duracion_minutos' => 35])->assertSessionHasNoErrors();
        $this->post('/servicios/'.$s->id_servicio.'/tiempos', ['id_especie' => $e->id_especie, 'peso_min' => 5, 'peso_max' => 10, 'duracion_minutos' => 20])->assertSessionHasErrors('peso_min');
        $this->post('/servicios/'.$s->id_servicio.'/tiempos', ['id_especie' => $e->id_especie, 'peso_min' => '5.01', 'peso_max' => 10, 'duracion_minutos' => 20])->assertSessionHasNoErrors();
        $this->post('/servicios/'.$s->id_servicio.'/tiempos', ['id_especie' => $e->id_especie, 'duracion_minutos' => 30])->assertSessionHasNoErrors();
        $this->get('/servicios/'.$s->id_servicio.'/editar')->assertOk()->assertSee('35');
        $this->ingresar('RECEPCION');
        $this->put('/servicios/'.$s->id_servicio, ['precio_base' => 1])->assertForbidden();
    }

    public function test_cu20_historial_y_precio_de_cita_se_conservan(): void
    {
        $this->ingresar();
        $pac = Paciente::factory()->create();
        $s = Servicio::factory()->create(['precio_base' => 100]);
        $c = Cita::factory()->create(['id_paciente' => $pac->id_paciente]);
        DetalleCita::create(['id_cita' => $c->id_cita, 'id_servicio' => $s->id_servicio, 'costo_estimado' => 100, 'tiempo_estimado_minutos' => 30]);
        $this->put('/servicios/'.$s->id_servicio, ['precio_base' => '120.00'])->assertSessionHasNoErrors();
        $s->update(['estado' => 'INACTIVO']);
        $this->ingresar('VETERINARIO');
        $this->post('/atenciones', ['id_paciente' => $pac->id_paciente, 'id_cita' => $c->id_cita, 'id_profesional' => Profesional::factory()->create()->id_persona, 'tipo_atencion' => 'VETERINARIA', 'motivo_consulta' => 'Control preventivo', 'estado' => 'EN_CURSO', 'fecha_hora_inicio' => now()->toDateTimeString(), 'servicios' => [['id_servicio' => $s->id_servicio, 'cantidad' => 1]]])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('atencion_servicios', ['id_servicio' => $s->id_servicio, 'precio_unitario' => 100]);
        $this->assertDatabaseHas('detalle_citas', ['id_cita' => $c->id_cita, 'costo_estimado' => 100, 'tiempo_estimado_minutos' => 30]);
    }

    public function test_cu25_paquete_servicios_repetidos_total_y_proteccion_de_suscripciones(): void
    {
        $this->ingresar();
        $s = Servicio::factory()->create();
        $d = ['nombre' => 'Paquete demo', 'precio' => '80.00', 'estado' => 'ACTIVO', 'servicios' => [['id_servicio' => $s->id_servicio, 'cantidad_incluida' => 3]]];
        $this->post('/paquetes', $d)->assertSessionHasNoErrors();
        $p = Paquete::sole();
        $this->get('/paquetes')->assertOk()->assertSee('Paquete demo')->assertSee('80.00');
        $this->get('/paquetes/'.$p->id_paquete.'/editar')->assertOk();
        $bad = $d;
        $bad['servicios'][] = $d['servicios'][0];
        $this->put('/paquetes/'.$p->id_paquete, $bad)->assertSessionHasErrors();
        $this->assertSame(3, (int) $p->detallePaquetes()->sum('cantidad_incluida'));
        Suscripcion::create(['id_paquete' => $p->id_paquete, 'id_paciente' => Paciente::factory()->create()->id_paciente, 'fecha_inicio' => today(), 'estado' => 'ACTIVO']);
        $this->put('/paquetes/'.$p->id_paquete, ['precio' => 70])->assertSessionHasErrors('servicios');
        $this->put('/paquetes/'.$p->id_paquete, ['descripcion' => 'Conservar contrato', 'estado' => 'INACTIVO'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('paquetes', ['id_paquete' => $p->id_paquete, 'precio' => 80, 'estado' => 'INACTIVO']);
        $this->deleteJson('/api/v1/paquetes/'.$p->id_paquete)->assertForbidden();
    }

    public function test_administrador_con_solo_consulta_no_escribe_y_ambito_ajeno_no_se_expone(): void
    {
        $u = $this->ingresar();
        $p = $this->producto(['uso_catalogo' => 'MEDICO']);
        $r = $u->roles()->first();
        $permiso = Permiso::firstOrCreate(['nombre' => 'VER_INVENTARIO'], ['codigo' => 'VER_INVENTARIO', 'modulo' => 'inventario']);
        $r->permisos()->sync([$permiso->id_permiso]);
        $r->update(['permisos_configurados' => true]);
        $this->get('/inventario')->assertOk()->assertDontSee('Nuevo producto');
        $this->get('/inventario/productos/crear')->assertForbidden();
        $this->put('/inventario/productos/'.$p->id_producto, ['nombre' => 'No autorizado'])->assertForbidden();
        $this->ingresar('RECEPCION');
        $this->getJson('/api/v1/productos/'.$p->id_producto.'?ambito=petshop')->assertForbidden();
    }

    public function test_lotes_hoy_treinta_y_treinta_y_uno_se_distinguen_y_baja_es_explicita(): void
    {
        $this->ingresar();
        $p = $this->producto(['control_lotes' => true]);
        $lotes = [];
        foreach (['AYER' => -1, 'HOY' => 0, 'TREINTA' => 30, 'TREINTA_Y_UNO' => 31] as $numero => $dias) {
            $l = $this->lote($p, ['numero_lote' => $numero, 'numero_normalizado' => $numero, 'fecha_vencimiento' => today()->addDays($dias)->toDateString()]);
            $this->entrada($p, '1.00', $l);
            $lotes[$numero] = $l;
        }
        $this->assertSame(400, Existencias::saldo($p));
        $this->assertSame(300, Existencias::disponible($p));
        $this->get('/inventario/lotes?vencimiento=POR_VENCER')->assertOk()->assertSee('HOY')->assertSee('TREINTA')->assertDontSee('TREINTA_Y_UNO')->assertDontSee('AYER');
        $d = ['id_producto' => $p->id_producto, 'id_lote' => $lotes['HOY']->id_lote, 'tipo_movimiento' => 'SALIDA', 'cantidad' => 1, 'motivo' => 'BAJA_VENCIMIENTO', 'justificacion' => 'Prueba'];
        $this->post('/inventario/movimientos', $d)->assertSessionHasErrors('id_lote');
        $d['id_lote'] = $lotes['AYER']->id_lote;
        $this->post('/inventario/movimientos', $d)->assertSessionHasNoErrors();
        $this->assertSame(300, Existencias::saldo($p));
    }

    public function test_api_duracion_y_paquetes_usan_validacion_completa(): void
    {
        $this->ingresar();
        $e = Especie::factory()->create();
        $s = Servicio::factory()->create();
        $regla = TiempoEstimado::create(['id_servicio' => $s->id_servicio, 'id_especie' => $e->id_especie, 'duracion_minutos' => 30]);
        $this->postJson('/api/v1/tiempos_estimados', ['id_servicio' => $s->id_servicio, 'id_especie' => $e->id_especie, 'duracion_minutos' => 20])->assertUnprocessable();
        $this->postJson('/api/v1/paquetes', ['nombre' => 'API', 'precio' => '10.00', 'servicios' => [['id_servicio' => $s->id_servicio, 'cantidad_incluida' => 2]]])->assertSuccessful()->assertJsonPath('data.cantidad_asistencias', 2);
        $this->postJson('/api/v1/detalle_paquetes', ['id_paquete' => 1, 'id_servicio' => $s->id_servicio, 'cantidad_incluida' => 8])->assertForbidden();
    }

    public function test_formulario_compra_admite_decimales_y_clave_no_se_presta_entre_usuarios(): void
    {
        $this->ingresar();
        $p = $this->producto();
        $this->entrada($p);
        $this->get('/compras/crear')->assertOk()->assertSee('step="0.01"', false);
        $d = ['id_producto' => $p->id_producto, 'tipo_movimiento' => 'SALIDA', 'cantidad' => '0.25', 'motivo' => 'AJUSTE', 'justificacion' => 'Conteo', 'clave_operacion' => $this->clave()];
        $this->post('/inventario/movimientos', $d)->assertSessionHasNoErrors();
        $this->ingresar();
        $this->post('/inventario/movimientos', $d)->assertSessionHasErrors('clave_operacion');
        $this->assertSame(975, Existencias::saldo($p));
    }

    public function test_importes_extremos_se_rechazan_sin_desbordar_ni_guardar_documentos(): void
    {
        $this->ingresar();
        $p = $this->producto(['precio_venta' => '99999999.99']);
        $pr = Proveedor::create(['nombre' => 'Límite', 'estado' => 'ACTIVO']);
        $this->post('/compras', ['id_proveedor' => $pr->id_proveedor, 'fecha' => today()->toDateString(), 'items' => [['id_producto' => $p->id_producto, 'cantidad' => '99999999.99', 'precio_unitario' => '99999999.99']]])->assertSessionHasErrors('monto');
        $m = MetodoPago::create(['nombre' => 'EFECTIVO', 'estado' => 'ACTIVO']);
        $this->post('/petshop/venta', ['id_metodo_pago' => $m->id_metodo_pago, 'items' => [['id_producto' => $p->id_producto, 'cantidad' => '99999999.99']]])->assertSessionHasErrors('monto');
        $this->assertDatabaseCount('compras', 0);
        $this->assertDatabaseCount('ventas', 0);
        $this->assertDatabaseCount('movimiento_inventarios', 0);
    }

    public function test_proveedor_historico_con_nit_sin_resolver_bloquea_nuevas_compras(): void
    {
        $this->ingresar();
        $p = $this->producto();
        $pr = Proveedor::create(['nombre' => 'Histórico sin normalizar', 'nit' => '12-345', 'estado' => 'ACTIVO']);
        $this->get('/compras/proveedores')->assertOk()->assertSee('NIT histórico pendiente de revisión');
        $this->post('/compras', ['id_proveedor' => $pr->id_proveedor, 'fecha' => today()->toDateString(), 'items' => [['id_producto' => $p->id_producto, 'cantidad' => 1, 'precio_unitario' => 1]]])->assertSessionHasErrors('id_proveedor');
        $this->assertDatabaseCount('compras', 0);
        $this->assertDatabaseCount('movimiento_inventarios', 0);
    }
    public function test_venta_requiere_administrador_para_descuento_de_linea_o_general(): void
    {
        $this->ingresar('RECEPCION');
        $producto = $this->producto();
        $this->entrada($producto, '2.00');
        $metodo = MetodoPago::create(['nombre' => 'EFECTIVO', 'estado' => 'ACTIVO']);
        $base = ['id_metodo_pago' => $metodo->getKey()];
        $linea = ['id_producto' => $producto->getKey(), 'cantidad' => 1];
        $this->post('/petshop/venta', $base + ['items' => [$linea + ['descuento' => '0.01']]])
            ->assertSessionHasErrors('items.0.descuento');
        $this->post('/petshop/venta', $base + ['items' => [$linea], 'descuento_general' => '0.01'])
            ->assertSessionHasErrors('descuento_general');
        $this->assertDatabaseCount('ventas', 0);
        $this->assertDatabaseCount('pagos', 0);
        $this->assertSame(200, Existencias::saldo($producto));

        $this->ingresar('ADMINISTRADOR');
        $this->post('/petshop/venta', $base + ['items' => [$linea + ['descuento' => '0.01']], 'descuento_general' => '0.01'])
            ->assertSessionHasNoErrors();
        $this->assertDatabaseHas('ventas', ['total' => '14.98']);
        $this->assertSame(100, Existencias::saldo($producto));
    }

}
