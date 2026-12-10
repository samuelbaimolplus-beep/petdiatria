<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\CajaPagos\Models\CierreCaja;
use App\Modulos\CajaPagos\Models\MetodoPago;
use App\Modulos\CajaPagos\Models\Pago;
use App\Modulos\CajaPagos\Models\SesionCaja;
use App\Modulos\CajaPagos\Services\SesionesCaja;
use App\Modulos\ClientesMascotas\Models\Especie;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\ClientesMascotas\Models\Raza;
use App\Modulos\InventarioProductos\Models\Lote;
use App\Modulos\InventarioProductos\Models\MovimientoInventario;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\ServiciosEspeciales\Models\PlanificacionDomicilio;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use App\Modulos\ServiciosEspeciales\Models\Vehiculo;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class MejorasOperativasTest extends TestCase
{
    use RefreshDatabase;

    private function usuario(array $roles, ?int $persona = null): Usuario
    {
        $u = Usuario::factory()->create($persona ? ['id_persona' => $persona] : []);
        foreach ($roles as $rol) {
            $u->roles()->attach(Rol::firstOrCreate(['nombre' => $rol], ['estado' => 'ACTIVO']));
        }
        return $u;
    }

    private function ingresar(Usuario $u): void
    {
        $this->actingAs($u)->withSession(['auth_password_hash' => $u->password_hash]);
    }

    public function test_informe_distingue_saldo_fisico_y_apto_y_exporta_con_filtros(): void
    {
        $this->ingresar($this->usuario(['SUPER_ADMIN']));
        $med = Producto::factory()->create(['nombre' => 'Medicamento agotado utilizable', 'uso_catalogo' => 'MEDICO', 'control_lotes' => true, 'stock_minimo' => 10]);
        $igual = Producto::factory()->create(['nombre' => 'Al mínimo', 'uso_catalogo' => 'PETSHOP', 'tipo' => 'INSUMO', 'control_lotes' => false, 'stock_minimo' => 2]);
        $bajo = Producto::factory()->create(['nombre' => 'Debajo del mínimo', 'uso_catalogo' => 'PETSHOP', 'tipo' => 'INSUMO', 'control_lotes' => false, 'stock_minimo' => 12]);
        Producto::factory()->create(['nombre' => 'Agotado', 'uso_catalogo' => 'PETSHOP', 'tipo' => 'INSUMO', 'control_lotes' => false, 'stock_minimo' => 1]);
        $alto = Producto::factory()->create(['nombre' => 'Sobre el mínimo', 'uso_catalogo' => 'PETSHOP', 'tipo' => 'INSUMO', 'control_lotes' => false, 'stock_minimo' => 1]);
        foreach ([$igual, $bajo, $alto] as $p) {
            MovimientoInventario::factory()->create(['id_producto' => $p->getKey(), 'id_lote' => null, 'id_detalle_compra' => null, 'tipo_movimiento' => 'ENTRADA', 'cantidad' => 2]);
        }
        foreach ([-3 => 8, 0 => 0, 5 => 2, 20 => 3, 45 => 4] as $dias => $cantidad) {
            $lote = Lote::factory()->create([
                'id_producto' => $med->getKey(), 'id_detalle_compra' => null, 'numero_lote' => 'L'.$dias,
                'numero_normalizado' => 'L'.$dias, 'estado' => $dias < 0 ? 'INACTIVO' : 'ACTIVO',
                'fecha_vencimiento' => Carbon::today('America/La_Paz')->addDays($dias)->toDateString(),
            ]);
            if ($cantidad) {
                MovimientoInventario::factory()->create(['id_producto' => $med->getKey(), 'id_lote' => $lote->getKey(), 'id_detalle_compra' => null, 'tipo_movimiento' => 'ENTRADA', 'cantidad' => $cantidad]);
            }
        }

        $this->get(route('reportes.inventario'))->assertOk()
            ->assertViewHas('stock', fn ($rows) => $rows->pluck('faltante', 'nombre')->all() == [
                'Agotado' => 1, 'Debajo del mínimo' => 10.0, 'Medicamento agotado utilizable' => 1.0, 'Al mínimo' => 0.0,
            ])->assertViewHas('lotes', fn ($rows) => $rows->pluck('estado')->all() === ['vencido', 'critico', 'proximo'])
            ->assertViewHas('stock', fn ($rows) => $rows->first()['estado'] === 'agotado');
        $this->get(route('reportes.inventario', ['producto' => $med->getKey(), 'horizonte' => 60, 'vencimiento' => 'proximo']))
            ->assertOk()->assertViewHas('lotes', fn ($rows) => $rows->count() === 2);
        foreach (['pdf' => '%PDF', 'xlsx' => 'PK'] as $formato => $firma) {
            $r = $this->get(route('reportes.inventario.exportar', ['formato' => $formato, 'producto' => $med->getKey(), 'seccion' => 'lotes', 'vencimiento' => 'vencido']))->assertOk();
            $this->assertStringStartsWith($firma, $r->getContent());
        }
        $this->getJson(route('notificaciones.index'))->assertOk()->assertJsonFragment(['id' => 'stock-'.$bajo->getKey()]);
    }

    public function test_sesiones_de_caja_separan_efectivo_digital_y_cierres_historicos(): void
    {
        $this->ingresar($this->usuario(['SUPER_ADMIN']));
        $historico = CierreCaja::factory()->create();
        $efectivo = MetodoPago::firstOrCreate(['nombre' => 'EFECTIVO'], ['estado' => 'ACTIVO']);
        $qr = MetodoPago::firstOrCreate(['nombre' => 'QR'], ['estado' => 'ACTIVO']);
        $propietario = Propietario::factory()->create();
        $base = ['id_propietario' => $propietario->getKey(), 'concepto' => 'Prueba de caja', 'monto' => '50.00'];
        $this->post(route('caja.sesion.abrir'), ['monto_inicial' => '0.00'])->assertSessionHasNoErrors();
        $primera = SesionCaja::sole();
        $this->postJson(route('caja.sesion.abrir'), ['monto_inicial' => '10.00'])->assertUnprocessable();
        $this->get(route('caja.sesion'))->assertOk()->assertSee('Caja abierta');
        $this->post(route('caja.sesion.cerrar', $primera), [
            'efectivo_contado' => '0.00', 'huella' => app(SesionesCaja::class)->resumen($primera)['huella'],
        ])->assertSessionHasNoErrors();
        $this->postJson(route('caja.cobro.store'), $base + ['id_metodo_pago' => $efectivo->getKey()])->assertUnprocessable()->assertJsonValidationErrors('caja');
        $this->post(route('caja.cobro.store'), $base + ['id_metodo_pago' => $qr->getKey()])->assertSessionHasNoErrors();
        $pagoFueraDeSesion = Pago::sole();
        $this->assertNull($pagoFueraDeSesion->id_sesion_caja);
        $this->post(route('caja.sesion.abrir'), ['monto_inicial' => '100.00'])->assertSessionHasNoErrors();
        $sesion = SesionCaja::whereNull('cierre')->sole();
        try {
            app(SesionesCaja::class)->validarDetalle($pagoFueraDeSesion, efectivo: true);
            $this->fail('Un cobro en efectivo no puede incorporarse a un pago fuera de sesión.');
        } catch (\Illuminate\Validation\ValidationException $e) {
            $this->assertArrayHasKey('caja', $e->errors());
        }
        $this->assertNull($pagoFueraDeSesion->fresh()->id_sesion_caja);
        foreach ([$efectivo, $qr] as $m) {
            $this->post(route('caja.cobro.store'), $base + ['id_metodo_pago' => $m->getKey()])->assertSessionHasNoErrors();
        }
        $anterior = app(SesionesCaja::class)->resumen($sesion)['huella'];
        $this->post(route('caja.egresos.store'), ['monto' => '10.00', 'concepto' => 'Compra oficina', 'categoria' => 'Caja chica'])->assertSessionHasNoErrors();
        $r = app(SesionesCaja::class)->resumen($sesion);
        $this->postJson(route('caja.sesion.cerrar', $sesion), ['huella' => $anterior, 'efectivo_contado' => '140.00'])
            ->assertUnprocessable()->assertJsonValidationErrors('huella');
        $this->assertSame(14000, $r['esperado']);
        $this->assertSame(10000, $r['ingresos']);
        $cobro = Pago::where('id_sesion_caja', $sesion->getKey())->orderBy('id_pago')->firstOrFail();
        $this->post(route('caja.anular', $cobro), ['motivo' => 'Anulación de efectivo para la prueba'])->assertSessionHasNoErrors();
        $r = app(SesionesCaja::class)->resumen($sesion);
        $this->assertSame(9000, $r['esperado']);
        $this->assertSame(5000, $r['ingresos']);
        $this->assertSame(1000, $r['salidas']);
        $datos = ['huella' => $r['huella'], 'efectivo_contado' => '89.00'];
        $this->postJson(route('caja.sesion.cerrar', $sesion), $datos)->assertUnprocessable()->assertJsonValidationErrors('justificacion_diferencia');
        $this->post(route('caja.sesion.cerrar', $sesion), $datos + ['justificacion_diferencia' => 'Diferencia de prueba autorizada.'])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('cierre_cajas', ['id_sesion_caja' => $sesion->getKey(), 'diferencia' => -1]);
        $this->assertNull($historico->fresh()->id_sesion_caja);
        $this->postJson(route('caja.sesion.cerrar', $sesion), $datos)->assertUnprocessable();
    }

    public function test_conteo_de_caja_pide_revision_sin_modificar_movimientos_y_alerta_solo_a_administracion(): void
    {
        $recepcion = $this->usuario(['RECEPCION']);
        $admin = $this->usuario(['SUPER_ADMIN']);
        $this->ingresar($recepcion);
        $this->post(route('caja.sesion.abrir'), ['monto_inicial' => '100.00'])->assertSessionHasNoErrors();
        $sesion = SesionCaja::sole();
        $rutaConteo = route('caja.sesion.conteo', $sesion);
        $datos = ['efectivo_contado' => '90.00', 'observaciones' => 'Revisar faltante de turno'];
        $this->post($rutaConteo, $datos)->assertSessionHasNoErrors();
        $this->post($rutaConteo, $datos)->assertSessionHasNoErrors();
        $this->assertSame(1, \App\Modulos\AdministracionSeguridad\Models\AuditoriaLog::where('accion', 'REGISTRAR_CONTEO_CAJA')->count());
        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseCount('cierre_cajas', 0);
        $this->getJson(route('notificaciones.index'))->assertOk()->assertJsonMissing(['tipo' => 'caja']);

        $this->ingresar($admin);
        $this->getJson(route('notificaciones.index'))->assertOk()->assertJsonFragment([
            'tipo' => 'caja', 'titulo' => 'Diferencia de caja por revisar', 'url' => route('caja.sesion').'#revision-conteo', 'sonido' => true,
        ])->assertJsonMissing(['detalle' => 'Revisar faltante de turno']);
        $this->get(route('caja.sesion'))->assertOk()->assertSee('Revisar faltante de turno');
        $this->post($rutaConteo, ['efectivo_contado' => '100.00'])->assertSessionHasNoErrors();
        $this->getJson(route('notificaciones.index'))->assertOk()->assertJsonMissing(['tipo' => 'caja']);
        $this->assertNull($sesion->fresh()->cierre);
    }

    public function test_administracion_habilita_transporte_desde_la_ficha_sin_reemplazar_el_rol_spa(): void
    {
        $profesional = Profesional::factory()->create();
        $spa = $this->usuario(['SPA'], $profesional->id_persona);
        $transporte = Rol::firstOrCreate(['nombre' => 'TRANSPORTE'], ['estado' => 'INACTIVO']);
        $ruta = route('profesionales.domicilio', $profesional);
        $this->ingresar($this->usuario(['RECEPCION']));
        $this->post($ruta, ['habilitado' => '1'])->assertForbidden();

        $this->ingresar($this->usuario(['SUPER_ADMIN']));
        $this->get(route('profesionales.show', $profesional))->assertOk()->assertSee('Habilitar servicio a domicilio');
        $this->postJson($ruta, ['habilitado' => '1'])->assertUnprocessable()->assertJsonValidationErrors('habilitado');
        $transporte->update(['estado' => 'ACTIVO']);
        $this->post($ruta, ['habilitado' => '1'])->assertSessionHasNoErrors();
        $this->assertTrue($spa->fresh()->hasRole('SPA'));
        $this->assertTrue($spa->fresh()->hasRole('TRANSPORTE'));
        $this->get(route('profesionales.show', $profesional))->assertOk()->assertSee('Retirar habilitación');
        $this->post($ruta, ['habilitado' => '0'])->assertSessionHasNoErrors();
        $this->assertSame(['SPA'], $spa->roles()->pluck('nombre')->all());
    }

    public function test_equipo_con_cobertura_conjunta_reserva_y_reasigna_sin_duplicar_visita(): void
    {
        $this->travelTo(Carbon::parse('2027-01-10 07:30:00', 'America/La_Paz'));
        $admin = $this->usuario(['SUPER_ADMIN']);
        $this->ingresar($admin);
        $perro = Especie::firstOrCreate(['nombre' => 'Perro']);
        $p = Paciente::factory()->create(['id_raza' => Raza::factory()->create(['id_especie' => $perro->getKey()])->getKey()]);
        $banio = Servicio::factory()->create(['nombre' => 'Baño móvil', 'categoria' => 'ESTETICA', 'disponible_domicilio' => true]);
        $corte = Servicio::factory()->create(['nombre' => 'Corte móvil', 'categoria' => 'ESTETICA', 'disponible_domicilio' => true]);
        foreach ([$banio, $corte] as $s) {
            TiempoEstimado::factory()->create(['id_servicio' => $s->getKey(), 'id_especie' => $perro->getKey(), 'peso_min' => null, 'peso_max' => null, 'duracion_minutos' => 30]);
        }
        $profesionales = [];
        $usuarios = [];
        foreach ([$banio, $corte, $banio, $banio] as $i => $s) {
            $pro = Profesional::factory()->create(['estado' => 'ACTIVO']);
            $pro->servicios()->attach($s);
            $pro->horarios()->create(['dia_semana' => 1, 'hora_inicio' => '08:00', 'hora_fin' => '17:00', 'estado' => 'ACTIVO']);
            $usuarios[] = $this->usuario($i === 3 ? ['SPA'] : ['SPA', 'TRANSPORTE'], $pro->getKey());
            $profesionales[] = $pro;
        }
        $unidad = Vehiculo::create(['placa' => 'MOV-123', 'modelo' => 'Prueba', 'estado' => 'DISPONIBLE']);
        $d = ['inicio' => '2027-01-11T09:00', 'fin' => '2027-01-11T15:00', 'traslado_minutos' => 15,
            'servicios' => [$banio->getKey(), $corte->getKey()], 'id_vehiculo' => $unidad->getKey(),
            'integrantes' => [$profesionales[0]->getKey(), $profesionales[1]->getKey()]];
        $this->get(route('domicilios.planificaciones'))->assertOk();
        $this->getJson(route('domicilios.planificaciones.sugerir', $d))->assertOk()->assertJsonCount(3);
        $this->postJson(route('domicilios.planificaciones.store'), array_replace($d, ['integrantes' => [$profesionales[0]->getKey()]]))->assertUnprocessable()->assertJsonValidationErrors('planificacion');
        $this->post(route('domicilios.planificaciones.store'), $d)->assertSessionHasNoErrors();
        $plan = PlanificacionDomicilio::sole();
        $this->postJson(route('domicilios.planificaciones.store'), $d)->assertUnprocessable();
        $this->get(route('domicilios.planificaciones.show', $plan))->assertOk();
        $datos = ['fecha' => '2027-01-11', 'id_paciente' => $p->getKey(), 'servicios' => $d['servicios']];
        $this->getJson(route('domicilios.equipos.horarios', $datos))->assertOk()->assertJsonFragment(['hora' => '10:00']);
        $this->postJson(route('domicilios.store'), $datos + ['id_planificacion' => $plan->getKey(), 'hora' => '10:00', 'direccion' => 'Barrio de prueba'])->assertCreated();
        $v = ServicioDomicilio::sole();
        $this->putJson(route('domicilios.planificaciones.update', $plan), array_replace($d, ['integrantes' => [$profesionales[1]->getKey(), $profesionales[3]->getKey()]]))->assertUnprocessable();
        $this->put(route('domicilios.planificaciones.update', $plan), array_replace($d, ['integrantes' => [$profesionales[1]->getKey(), $profesionales[2]->getKey()]]))->assertSessionHasNoErrors();
        $this->assertSame('Barrio de prueba', $v->fresh()->direccion);
        $this->assertDatabaseCount('citas', 1);
        $this->assertTrue($usuarios[1]->hasRole('SPA') && $usuarios[1]->hasRole('TRANSPORTE'));
        $this->getJson(route('notificaciones.index'))->assertOk()->assertJsonFragment(['titulo' => 'Equipo actualizado']);
        $this->travelTo(Carbon::parse('2027-01-11 07:30:00', 'America/La_Paz'));
        $this->ingresar($usuarios[0]);
        $this->get(route('domicilios.planificaciones.show', $plan))->assertForbidden();
        $this->ingresar($usuarios[1]);
        $this->put(route('domicilios.planificaciones.update', $plan), $d)->assertForbidden();
        $this->post(route('domicilios.planificaciones.recorrido', $plan), ['accion' => 'iniciar'])->assertSessionHasNoErrors();
        $visita = route('domicilios.planificaciones.visita', [$plan, $v]);
        $this->postJson($visita, ['accion' => 'llegar'])->assertUnprocessable();
        foreach (['desplazar', 'llegar', 'atender'] as $accion) {
            $this->post($visita, ['accion' => $accion])->assertSessionHasNoErrors();
        }
        $this->assertNotNull($v->fresh()->llegada_real);
        $this->postJson(route('domicilios.planificaciones.recorrido', $plan), ['accion' => 'finalizar'])->assertUnprocessable();
        $this->assertDatabaseHas('citas', ['id_cita' => $v->id_cita, 'estado' => 'EN_ATENCION']);
        $this->get(route('atenciones.create', ['cita_id' => $v->id_cita]))->assertOk();
        $this->postJson(route('atenciones.store'), [
            'id_paciente' => $p->getKey(), 'id_cita' => $v->id_cita, 'id_profesional' => $v->cita->fresh()->id_profesional,
            'tipo_atencion' => 'ESTETICA', 'estado' => 'EN_CURSO', 'fecha_hora_inicio' => now()->toDateTimeString(),
            'servicios' => [
                ['id_servicio' => $banio->getKey(), 'cantidad' => 1, 'id_profesional_ejecutor' => $profesionales[2]->getKey()],
                ['id_servicio' => $corte->getKey(), 'cantidad' => 1, 'id_profesional_ejecutor' => $profesionales[1]->getKey()],
            ],
        ])->assertCreated();
        $this->assertDatabaseHas('atencion_servicios', ['id_servicio' => $banio->getKey(), 'id_profesional_ejecutor' => $profesionales[2]->getKey()]);
        $atencion = \App\Modulos\AgendaAtencion\Models\Atencion::sole();
        $this->post(route('atenciones.finalizar', $atencion))->assertSessionHasNoErrors();
        $this->post($visita, ['accion' => 'salir'])->assertSessionHasNoErrors();
        $this->post(route('domicilios.planificaciones.recorrido', $plan), ['accion' => 'finalizar'])->assertSessionHasNoErrors();
        $this->assertSame('FINALIZADO', $plan->fresh()->estado);
        $this->assertNotNull($v->fresh()->salida_real);

    }
}
