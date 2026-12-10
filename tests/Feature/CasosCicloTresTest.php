<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Cargo;
use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Models\Recordatorio;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\CajaPagos\Models\MetodoPago;
use App\Modulos\CajaPagos\Models\Pago;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Raza;
use App\Modulos\ServiciosEspeciales\Models\Paquete;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use App\Modulos\ServiciosEspeciales\Models\Vehiculo;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class CasosCicloTresTest extends TestCase
{
    use RefreshDatabase;

    private function ingresar(string $rol = 'SUPER_ADMIN'): void
    {
        $usuario = Usuario::factory()->create(['estado' => 'ACTIVO']);
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => $rol])->getKey());
        $this->actingAs($usuario)->withSession(['auth_password_hash' => $usuario->password_hash]);
    }

    public function test_salida_pide_confirmacion_e_invalida_el_acceso(): void
    {
        $this->ingresar();
        $respuesta = $this->get(route('perfil.index'))->assertOk()->assertSee('confirmar-cierre-sesion')
            ->assertSee('¿Cerrar sesión?');
        $this->assertStringContainsString('no-store', $respuesta->headers->get('Cache-Control'));
        $this->post(route('logout'))->assertRedirect();
        $this->assertGuest();
        $this->get(route('perfil.index'))->assertRedirect(route('login'));
    }

    public function test_gratuidad_exige_autorizacion_y_no_genera_recibo(): void
    {
        $atencion = Atencion::factory()->create(['total_final' => 70, 'estado' => 'COMPLETADA']);
        $this->ingresar('RECEPCION');
        $this->post(route('caja.gratuidad', $atencion), ['motivo' => 'Cortesía autorizada'])->assertForbidden();
        $this->ingresar();
        $this->post(route('caja.gratuidad', $atencion), ['motivo' => 'Cortesía autorizada'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals(0, $atencion->fresh()->saldo_pendiente);
        $this->assertEquals('Cortesía autorizada', $atencion->fresh()->motivo_gratuidad);
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_urgencia_provisional_conserva_el_paciente_al_asociar_propietario(): void
    {
        $this->ingresar();
        $pacienteConPropietario = Paciente::factory()->create();
        $raza = Raza::factory()->create();
        $servicio = Servicio::factory()->create(['estado' => 'ACTIVO', 'categoria' => 'VETERINARIA']);
        $profesional = Profesional::factory()->create(['estado' => 'ACTIVO']);
        $this->get(route('mascotas.provisional'))->assertOk()->assertSee('CU06');
        $this->post(route('mascotas.provisional.store'), [
            'nombre' => 'Paciente provisional', 'id_raza' => $raza->getKey(), 'sexo' => 'MACHO', 'estado' => 'ACTIVO',
        ])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('pacientes', ['nombre' => 'Paciente provisional', 'id_propietario' => null]);
        $this->get(route('atenciones.create-urgente'))->assertOk()->assertSee('CU15');

        $this->post(route('atenciones.store-urgente'), [
            'provisional_nombre' => 'Paciente encontrado',
            'provisional_id_raza' => $raza->getKey(),
            'provisional_sexo' => 'HEMBRA',
            'id_servicio' => $servicio->getKey(),
            'id_profesional' => $profesional->getKey(),
            'motivo_urgencia' => 'Ingreso sin identificación del tutor',
        ])->assertSessionHasNoErrors()->assertRedirect();

        $paciente = Paciente::where('nombre', 'Paciente encontrado')->sole();
        $atencion = Atencion::where('id_paciente', $paciente->getKey())->sole();
        $this->assertNull($paciente->id_propietario);
        $this->assertNotNull($paciente->fichaMedica);
        $this->get(route('atenciones.show', $atencion))->assertOk();
        $this->get(route('mascotas.show', $paciente))->assertOk();
        $this->put(route('mascotas.update', $paciente), [
            'nombre' => $paciente->nombre, 'id_raza' => $raza->getKey(),
            'sexo' => 'HEMBRA', 'estado' => 'ACTIVO',
            'id_propietario' => $pacienteConPropietario->id_propietario,
        ])->assertSessionHasNoErrors();
        $this->assertEquals($pacienteConPropietario->id_propietario, $paciente->fresh()->id_propietario);
        $this->assertCount(1, $paciente->atenciones);
    }

    public function test_entrada_edita_signos_y_genera_un_solo_recordatorio_editable(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create();
        $fecha = now()->addDays(7)->toDateString();
        $this->post(route('historial.entradas.store', $paciente), [
            'motivo_consulta' => 'Control', 'tipo' => 'CONTROL', 'anamnesis' => 'Control de rutina',
            'peso' => '10.20', 'fecha_reconsulta' => $fecha,
        ])->assertSessionHasNoErrors();
        $atencion = $paciente->atenciones()->sole();
        $this->get(route('historial.entradas.edit', [$paciente, $atencion]))->assertOk()->assertSee('CU08');
        $datos = [
            'motivo_consulta' => 'Control corregido', 'anamnesis' => 'Verificación',
            'sintomas' => null, 'examen_fisico' => null, 'conclusion' => null,
            'observaciones_clinicas' => null, 'fecha_reconsulta' => $fecha,
            'peso' => '10.50',
        ];
        for ($i = 0; $i < 2; $i++) {
            $this->put(route('historial.entradas.update', [$paciente, $atencion]), $datos)->assertSessionHasNoErrors();
        }

        $this->assertDatabaseCount('atenciones', 1);
        $this->assertDatabaseCount('registro_signos_vitales', 1);
        $this->assertDatabaseHas('registro_signos_vitales', ['peso' => '10.50']);
        $this->post(route('historial.procedimientos.store', [$paciente, $atencion]), [
            'descripcion' => 'Limpieza de herida', 'fecha_hora' => now()->format('Y-m-d\TH:i'),
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('procedimientos', ['descripcion' => 'Limpieza de herida', 'id_atencion' => $atencion->getKey()]);

        $recordatorio = Recordatorio::sole();
        $this->get(route('recordatorios.edit', $recordatorio))->assertOk()->assertSee('CU26');
        $this->put(route('recordatorios.update', $recordatorio), [
            'fecha_hora_programada' => $fecha.'T11:00', 'mensaje' => 'Confirmar horario de control', 'medio_envio' => 'WHATSAPP',
        ])->assertSessionHasNoErrors();
        $this->assertEquals('WHATSAPP', $recordatorio->fresh()->medio_envio);
    }

    public function test_unidad_impide_cruces_y_cambio_de_estado_hasta_cancelar(): void
    {
        $this->ingresar();
        $this->post(route('domicilios.unidades.store'), [
            'placa' => '1234 abc', 'modelo' => 'Vehículo de prueba', 'estado' => 'DISPONIBLE',
        ])->assertSessionHasNoErrors();
        $unidad = Vehiculo::sole();
        $this->get(route('domicilios.unidades.index'))->assertOk()->assertSee('1234 ABC');
        $inicio = Carbon::tomorrow()->setTime(10, 0);
        $fin = $inicio->copy()->addHour();
        $cita = Cita::factory()->create(['estado' => 'CONFIRMADA', 'fecha_hora_inicio' => $inicio, 'fecha_hora_fin' => $fin]);
        $solicitud = ServicioDomicilio::create(['id_cita' => $cita->getKey(), 'id_vehiculo' => $unidad->getKey(), 'estado' => 'PENDIENTE']);
        $agenda = app(AgendaCitas::class);

        try {
            $agenda->reservar(null, $inicio, $fin, null, fn () => true, $unidad->getKey());
            $this->fail('La unidad no debe permitir dos solicitudes en el mismo intervalo.');
        } catch (ValidationException $e) {
            $this->assertArrayHasKey('id_vehiculo', $e->errors());
        }
        $this->put(route('domicilios.unidades.update', $unidad), [
            'placa' => '1234 ABC', 'modelo' => $unidad->modelo, 'estado' => 'MANTENIMIENTO',
        ])->assertSessionHasErrors('estado');
        $this->post(route('domicilios.cambiar-estado', $solicitud), ['estado' => 'CANCELADO'])->assertSessionHasNoErrors();
        $this->assertTrue($agenda->reservar(null, $inicio, $fin, null, fn () => true, $unidad->getKey()));
    }

    public function test_cargo_pago_dividido_y_anticipo_con_reenvio(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create();
        $efectivo = MetodoPago::factory()->create(['nombre' => 'Efectivo', 'estado' => 'ACTIVO']);
        $qr = MetodoPago::factory()->create(['nombre' => 'QR', 'estado' => 'ACTIVO']);
        $this->post(route('caja.cargos.store'), [
            'id_propietario' => $paciente->id_propietario, 'concepto' => 'Servicio de control', 'monto' => '120.00',
        ])->assertSessionHasNoErrors();
        $cargo = Cargo::sole();
        $this->put(route('caja.cargos.update', $cargo), ['concepto' => 'Servicio de control', 'monto' => '100.00'])->assertSessionHasNoErrors();
        $this->get(route('caja.cargos'))->assertOk()->assertSee('Servicio de control');
        $this->get(route('caja.cobro', ['id_cargo' => $cargo->getKey()]))->assertOk()->assertSee('Dividir el pago');
        $this->post(route('caja.cobro.store'), [
            'id_cargo' => $cargo->getKey(), 'monto' => '100.00',
            'id_metodo_pago' => $efectivo->getKey(), 'id_segundo_metodo' => $qr->getKey(), 'monto_segundo_metodo' => '60.00',
        ])->assertSessionHasNoErrors();
        $this->assertSame(0, $cargo->fresh()->saldoCentavos());
        $this->assertDatabaseHas('detalle_pagos', ['id_metodo_pago' => $efectivo->getKey(), 'monto' => 40]);
        $this->assertDatabaseHas('detalle_pagos', ['id_metodo_pago' => $qr->getKey(), 'monto' => 60]);

        $this->post(route('caja.cobro.store'), [
            'id_propietario' => $paciente->id_propietario, 'monto' => '50.00', 'es_anticipo' => true,
            'id_metodo_pago' => $qr->getKey(), 'concepto' => 'Anticipo de control',
        ])->assertSessionHasNoErrors();
        $anticipo = Pago::where('es_anticipo', true)->sole();
        $atencion = Atencion::factory()->create(['id_paciente' => $paciente->getKey(), 'total_final' => 80, 'estado' => 'COMPLETADA']);
        $datos = ['id_atencion' => $atencion->getKey(), 'monto' => '30.00', 'clave_aplicacion' => (string) Str::uuid()];
        $this->post(route('caja.anticipos.aplicar', $anticipo), $datos)->assertSessionHasNoErrors();
        $this->post(route('caja.anticipos.aplicar', $anticipo), $datos)->assertSessionHasNoErrors();
        $this->assertEquals(50, $atencion->fresh()->saldo_pendiente);
        $this->assertSame(2000, $anticipo->anticipoDisponibleCentavos());
        $this->assertDatabaseCount('pagos', 2);
    }

    public function test_domicilio_muestra_el_error_y_guarda_al_configurar_la_duracion(): void
    {
        $this->ingresar('RECEPCION');
        $paciente = Paciente::factory()->create(['estado' => 'ACTIVO']);
        $profesional = Profesional::factory()->create(['estado' => 'ACTIVO']);
        $servicio = Servicio::factory()->create(['estado' => 'ACTIVO', 'disponible_domicilio' => true, 'categoria' => 'ESTETICA']);
        $profesional->servicios()->attach($servicio);
        $unidad = Vehiculo::create(['placa' => 'TEST 001', 'modelo' => 'Prueba', 'estado' => 'DISPONIBLE']);
        $fecha = Carbon::tomorrow();
        $profesional->horarios()->create([
            'dia_semana' => $fecha->dayOfWeekIso, 'hora_inicio' => '09:00', 'hora_fin' => '12:00', 'estado' => 'ACTIVO',
        ]);
        $datos = [
            'id_paciente' => $paciente->getKey(), 'id_profesional' => $profesional->getKey(),
            'id_vehiculo' => $unidad->getKey(), 'fecha' => $fecha->toDateString(), 'hora' => '10:00',
            'servicios' => [$servicio->getKey()], 'direccion' => 'Dirección de prueba', 'distancia_estimada' => '2.55',
        ];

        $this->from(route('domicilios.create'))->post(route('domicilios.store'), $datos)
            ->assertRedirect(route('domicilios.create'))->assertSessionHasErrors('id_servicio')
            ->assertSessionHasInput('direccion', $datos['direccion'])
            ->assertSessionHasInput('id_profesional', $datos['id_profesional'])
            ->assertSessionHasInput('id_vehiculo', $datos['id_vehiculo'])
            ->assertSessionHasInput('servicios', $datos['servicios']);
        $this->get(route('domicilios.create'))->assertOk()->assertSee('no tiene una duración configurada')
            ->assertSee('checked', false)->assertSee($datos['direccion']);
        $this->assertDatabaseCount('citas', 0);

        TiempoEstimado::create([
            'id_servicio' => $servicio->getKey(), 'id_especie' => $paciente->raza->id_especie, 'duracion_minutos' => 30,
        ]);
        $this->post(route('domicilios.store'), $datos)->assertSessionHasNoErrors()->assertRedirect(route('domicilios.index'));
        $this->get(route('domicilios.index'))->assertOk()->assertSee('programado con éxito');
        $cita = Cita::sole();
        $this->assertEquals('DOMICILIO', $cita->origen);
        $this->assertDatabaseHas('servicio_domicilios', ['id_cita' => $cita->getKey(), 'id_vehiculo' => $unidad->getKey()]);

        $otroProfesional = Profesional::factory()->create(['estado' => 'ACTIVO']);
        $otroProfesional->servicios()->attach($servicio);
        $otroProfesional->horarios()->create([
            'dia_semana' => $fecha->dayOfWeekIso, 'hora_inicio' => '09:00', 'hora_fin' => '12:00', 'estado' => 'ACTIVO',
        ]);
        $consulta = [
            'id_paciente' => $paciente->getKey(), 'id_profesional' => $otroProfesional->getKey(),
            'id_vehiculo' => $unidad->getKey(), 'fecha' => $fecha->toDateString(), 'servicios' => [$servicio->getKey()],
        ];
        $respuesta = $this->getJson(route('domicilios.disponibilidad', $consulta))->assertOk();
        $horas = array_column($respuesta->json('slots'), 'hora');
        $this->assertContains('09:30', $horas);
        $this->assertNotContains('09:45', $horas);
        $this->assertNotContains('10:00', $horas);
        $this->assertContains('10:30', $horas);

        $atencionDatos = [
            'id_cita' => $cita->getKey(), 'id_paciente' => $paciente->getKey(), 'id_profesional' => $profesional->getKey(),
            'tipo_atencion' => 'ESTETICA', 'estado' => 'EN_CURSO', 'fecha_hora_inicio' => $fecha->copy()->setTime(10, 0)->toDateTimeString(),
            'servicios' => [['id_servicio' => $servicio->getKey(), 'cantidad' => 1]],
        ];
        $this->postJson(route('atenciones.store'), $atencionDatos)->assertCreated()->assertJsonStructure(['id', 'message']);
        $atencion = Atencion::sole();
        $this->assertSame($cita->getKey(), $atencion->id_cita);
        $this->assertDatabaseHas('servicio_domicilios', ['id_cita' => $cita->getKey(), 'estado' => 'EN_ATENCION']);
        $this->assertEquals(round(30 + $cita->detalleCitas()->sole()->costo_estimado, 2), $atencion->total_final);
        $this->postJson(route('atenciones.store'), $atencionDatos)->assertUnprocessable()->assertJsonValidationErrors('id_cita');
        $this->post(route('atenciones.finalizar', $atencion), [
            'conformidad' => 'Servicio recibido.', 'observaciones_cierre' => 'Pelaje limpio.',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('servicio_domicilios', ['id_cita' => $cita->getKey(), 'estado' => 'COMPLETADO', 'conformidad' => 'Servicio recibido.']);
        $this->assertDatabaseHas('atencion_esteticas', ['id_atencion' => $atencion->getKey(), 'observaciones_cierre' => 'Pelaje limpio.']);
        $this->assertEquals($atencion->total_final, $atencion->fresh()->total_final);
        $metodo = MetodoPago::factory()->create(['nombre' => 'Efectivo', 'estado' => 'ACTIVO']);
        $this->post(route('caja.cobro.store'), [
            'id_atencion' => $atencion->getKey(), 'id_metodo_pago' => $metodo->getKey(), 'monto' => $atencion->total_final,
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pago_atencions', ['id_atencion' => $atencion->getKey(), 'monto_aplicado' => $atencion->total_final]);
        $this->assertDatabaseCount('pago_atencions', 1);
    }

    public function test_estetica_muestra_el_error_y_guarda_con_un_servicio_estetico(): void
    {
        $this->ingresar('ESTETICO');
        $paciente = Paciente::factory()->create(['estado' => 'ACTIVO']);
        $profesional = Profesional::factory()->create(['estado' => 'ACTIVO']);
        $servicio = Servicio::factory()->create(['estado' => 'ACTIVO', 'categoria' => 'ESTETICA', 'precio_base' => 50]);
        $datos = [
            'id_paciente' => $paciente->getKey(), 'id_profesional' => $profesional->getKey(),
            'tipo_atencion' => 'ESTETICA', 'fecha_hora_inicio' => now()->format('Y-m-d\TH:i'), 'estado' => 'EN_CURSO',
            'modalidad' => 'BAÑO Y CORTE', 'estado_pelaje' => 'BUENO',
            'motivo_consulta' => '',
        ];
        $this->from(route('atenciones.create'))->post(route('atenciones.store'), $datos)
            ->assertRedirect(route('atenciones.create'))->assertSessionHasErrors('servicios');
        $this->get(route('atenciones.create'))->assertOk()->assertSee('Seleccione un servicio o una promoción para la atención estética.');
        $this->assertDatabaseCount('atenciones', 0);

        $this->post(route('atenciones.store'), $datos + [
            'servicios' => [['id_servicio' => $servicio->getKey(), 'cantidad' => 1, 'descuento' => '0.25']],
        ])->assertSessionHasErrors('servicios.0.descuento');
        $this->assertDatabaseCount('atenciones', 0);

        $this->ingresar('SUPER_ADMIN');
        $this->post(route('atenciones.store'), $datos + ['servicios' => [
            ['id_servicio' => $servicio->getKey(), 'cantidad' => 1],
            ['id_servicio' => $servicio->getKey(), 'cantidad' => 1, 'descuento' => '50.01'],
        ]])->assertSessionHasErrors('servicios.1.descuento');
        $this->assertDatabaseCount('atenciones', 0);
        $this->assertDatabaseCount('atencion_servicios', 0);

        $this->post(route('atenciones.store'), $datos + [
            'servicios' => [['id_servicio' => $servicio->getKey(), 'cantidad' => 1, 'descuento' => '0.25']],
        ])->assertSessionHasNoErrors()->assertRedirect();
        $atencion = Atencion::sole();
        $this->assertDatabaseHas('atencion_esteticas', ['id_atencion' => $atencion->getKey(), 'modalidad' => 'BAÑO Y CORTE']);
        $this->assertEquals(49.75, $atencion->total_final);
    }

    public function test_atencion_medica_requiere_motivo_de_consulta(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create();
        $profesional = Profesional::factory()->create(['estado' => 'ACTIVO']);

        $this->from(route('atenciones.create'))->post(route('atenciones.store'), [
            'id_paciente' => $paciente->getKey(),
            'id_profesional' => $profesional->getKey(),
            'tipo_atencion' => 'VETERINARIA',
            'fecha_hora_inicio' => now()->format('Y-m-d\TH:i'),
            'estado' => 'EN_CURSO',
            'motivo_consulta' => '',
        ])->assertRedirect(route('atenciones.create'))->assertSessionHasErrors('motivo_consulta');
        $this->assertDatabaseCount('atenciones', 0);
    }

    public function test_tarifa_y_promocion_hacen_cotizacion_persistente(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create();
        $servicio = Servicio::factory()->create(['precio_base' => 100, 'estado' => 'ACTIVO', 'categoria' => 'ESTETICA']);
        $profesional = Profesional::factory()->create(['estado' => 'ACTIVO']);
        $this->put(route('servicios.tarifas.update', [$servicio, $paciente->raza->id_especie]), ['precio' => '120.00'])->assertSessionHasNoErrors();
        $this->assertEquals(100, $servicio->fresh()->precioParaEspecie(null));
        $this->assertEquals(120, $servicio->fresh()->precioParaEspecie($paciente->raza->id_especie));
        $this->post(route('paquetes.store'), [
            'nombre' => 'Oferta de prueba', 'precio' => '100.00', 'es_promocion' => 1, 'descuento_porcentaje' => '10.00',
            'vigente_desde' => today()->toDateString(), 'vigente_hasta' => today()->toDateString(),
            'id_especie_promocion' => $paciente->raza->id_especie,
            'servicios' => [['id_servicio' => $servicio->getKey(), 'cantidad_incluida' => 1]],
        ])->assertSessionHasNoErrors();
        $oferta = Paquete::sole();
        $this->get(route('atenciones.create'))->assertOk()->assertSee('Oferta de prueba');
        $this->post(route('atenciones.store'), [
            'id_paciente' => $paciente->getKey(), 'id_profesional' => $profesional->getKey(), 'tipo_atencion' => 'ESTETICA',
            'fecha_hora_inicio' => now()->toDateTimeString(), 'estado' => 'EN_CURSO', 'id_promocion' => $oferta->getKey(),
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('atenciones', ['id_promocion' => $oferta->getKey(), 'total_final' => 90]);
        $this->assertDatabaseHas('atencion_servicios', ['id_servicio' => $servicio->getKey(), 'precio_unitario' => 120, 'descuento' => 30]);
    }
}
