<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Permiso;
use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\BloqueoAgenda;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\CajaPagos\Models\DetallePago;
use App\Modulos\CajaPagos\Models\MetodoPago;
use App\Modulos\CajaPagos\Models\Pago;
use App\Modulos\CajaPagos\Models\CierreCaja;
use App\Modulos\CajaPagos\Services\CierrePeriodo;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\GestionClinica\Models\AtencionVeterinaria;
use App\Modulos\GestionClinica\Models\Tratamiento;
use App\Modulos\ServiciosEspeciales\Models\Cirugia;
use App\Modulos\ServiciosEspeciales\Models\ControlCirugia;
use App\Modulos\ServiciosProfesionales\Models\HorarioProfesional;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Blade;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Str;
use Tests\TestCase;

class OnceCasosAlineadosTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        Carbon::setTestNow(Carbon::parse('2026-11-01 12:00:00', 'America/La_Paz'));
    }

    protected function tearDown(): void
    {
        Carbon::setTestNow();
        parent::tearDown();
    }

    private function ingresar(string $nombre): Usuario
    {
        $u = Usuario::factory()->create();
        $r = Rol::firstOrCreate(['nombre' => $nombre], ['estado' => 'ACTIVO']);
        $u->roles()->attach($r->id_rol);
        $this->withSession(['auth_password_hash' => $u->password_hash])->actingAs($u);

        return $u;
    }

    private function clinica(): Atencion
    {
        $a = Atencion::factory()->create(['id_cita' => null, 'estado' => 'EN_CURSO', 'total_final' => 100]);
        AtencionVeterinaria::create(['id_atencion' => $a->id_atencion, 'motivo_consulta' => 'Prueba clínica']);

        return $a;
    }

    private function agenda(): array
    {
        $p = Paciente::factory()->create();
        $prof = Profesional::factory()->create();
        $s = Servicio::factory()->create(['estado' => 'ACTIVO', 'precio_base' => 100, 'categoria' => 'VETERINARIA']);
        $prof->servicios()->attach($s->id_servicio);
        HorarioProfesional::create(['id_profesional' => $prof->id_persona, 'dia_semana' => 1, 'hora_inicio' => '08:00', 'hora_fin' => '12:00', 'estado' => 'ACTIVO']);
        TiempoEstimado::create(['id_servicio' => $s->id_servicio, 'id_especie' => $p->raza->id_especie, 'duracion_minutos' => 30]);

        return [$p, $prof, $s];
    }

    private function cobro(Atencion $a, array $extra = []): array
    {
        $metodo = MetodoPago::firstOrCreate(['nombre' => 'EFECTIVO'], ['estado' => 'ACTIVO']);

        return array_replace(['id_atencion' => $a->id_atencion, 'id_metodo_pago' => $metodo->id_metodo_pago, 'monto' => '40.00', 'descuento' => '0.00', 'clave_operacion' => (string) Str::uuid()], $extra);
    }

    public function test_administracion_abre_usuarios_y_roles_en_sus_vistas_correspondientes(): void
    {
        $this->ingresar('SUPER_ADMIN');

        $this->get(route('usuarios.index'))
            ->assertOk()
            ->assertSee('Crear usuario')
            ->assertSee(route('usuarios.index', ['tab' => 'roles']))
            ->assertDontSee('Guardar permisos');

        $this->get(route('usuarios.index', ['tab' => 'roles']))
            ->assertOk()
            ->assertSee('Matriz de permisos')
            ->assertSee('Guardar permisos')
            ->assertDontSee('Crear usuario');

        $this->get(route('usuarios.accesos'))->assertOk();
        $this->get(route('usuarios.auditoria'))->assertOk();
        $this->get(route('configuracion.index'))->assertOk();
        $this->get(route('configuracion.plantillas'))->assertOk();

        $this->ingresar('SIN_PERMISOS_ADMINISTRACION');
        $this->get(route('usuarios.index', ['tab' => 'roles']))->assertForbidden();
        $this->get(route('usuarios.accesos'))->assertForbidden();
        $this->get(route('usuarios.auditoria'))->assertForbidden();
        $this->get(route('configuracion.index'))->assertForbidden();
        $this->get(route('configuracion.plantillas'))->assertForbidden();
    }

    public function test_cu04_matriz_retira_accesos_y_guarda_fila_vacia(): void
    {
        $this->ingresar('SUPER_ADMIN');
        $admin = Rol::create(['nombre' => 'ADMIN', 'estado' => 'ACTIVO']);
        $permiso = Permiso::where('codigo', 'VER_CAJA')->firstOrFail();
        $this->post('/roles/permisos', ['roles_incluidos' => [$admin->id_rol], 'permisos' => [$admin->id_rol => [$permiso->id_permiso]]])->assertRedirect();
        $u = $this->ingresar('ADMIN');
        $this->assertTrue($u->canAccessModule('caja'));
        $this->assertFalse($u->canAccessModule('caja', 'write'));
        $this->get('/caja')->assertOk();
        $this->post('/caja/cobro', [])->assertForbidden();
        $this->ingresar('SUPER_ADMIN');
        $this->post('/roles/permisos', ['roles_incluidos' => [$admin->id_rol]])->assertRedirect();
        $this->assertSame(0, $admin->permisos()->count());
        $this->ingresar('ADMIN');
        $this->get('/caja')->assertForbidden();
    }

    public function test_cu04_rechaza_matriz_invalida_y_nombre_duplicado_normalizado(): void
    {
        $this->ingresar('SUPER_ADMIN');
        $r = Rol::create(['nombre' => 'EQUIPO_NUEVO', 'estado' => 'ACTIVO']);
        $this->post('/roles', ['nombre' => ' equipo nuevo '])->assertSessionHasErrors('nombre');
        $this->post('/roles/permisos', ['roles_incluidos' => [$r->id_rol], 'permisos' => [$r->id_rol => [999999]]])->assertSessionHasErrors();
        $this->assertFalse((bool) $r->fresh()->permisos_configurados);
        $this->put('/roles/'.Rol::where('nombre', 'SUPER_ADMIN')->value('id_rol'), ['nombre' => 'OTRO'])->assertSessionHasErrors('nombre');
    }

    public function test_cu09_persisten_campos_y_no_se_modifica_tratamiento_ajeno(): void
    {
        $this->ingresar('VETERINARIO');
        $a = $this->clinica();
        $datos = ['medicamento' => 'Terapia de prueba', 'dosis' => '1 unidad', 'frecuencia' => 'Cada 12 horas', 'via_administracion' => 'Tópica', 'duracion_dias' => 7, 'instrucciones' => 'Indicaciones de demostración'];
        $this->post('/atenciones/'.$a->id_atencion.'/tratamientos', $datos)->assertRedirect();
        $t = Tratamiento::firstOrFail();
        $this->assertSame('Tópica', $t->via_administracion);
        $this->assertEquals(7, $t->duracion_dias);
        $this->assertSame($datos['instrucciones'], $t->indicaciones);
        $this->get('/atenciones/'.$a->id_atencion)->assertOk()->assertSee('Tópica')->assertSee('Cada 12 horas');
        $this->put('/atenciones/'.$a->id_atencion.'/tratamientos/'.$t->id_tratamiento, ['duracion_dias' => 10])->assertRedirect();
        $this->assertEquals(10, $t->fresh()->duracion_dias);
        $otra = $this->clinica();
        $this->put('/atenciones/'.$otra->id_atencion.'/tratamientos/'.$t->id_tratamiento, ['descripcion' => 'Invasión'])->assertNotFound();
        $this->assertNotSame('Invasión', $t->fresh()->descripcion);
    }

    public function test_cu09_historico_no_inventa_via_y_recepcion_no_escribe(): void
    {
        $this->ingresar('VETERINARIO');
        $a = $this->clinica();
        $t = Tratamiento::create(['id_paciente' => $a->id_paciente, 'descripcion' => 'Tratamiento histórico', 'estado' => 'ACTIVO']);
        $a->atencionVeterinaria->tratamientos()->attach($t->id_tratamiento);
        $this->get('/atenciones/'.$a->id_atencion)->assertOk()->assertSee('Tratamiento histórico')->assertSee('No registrada');
        $this->ingresar('RECEPCION');
        $this->post('/atenciones/'.$a->id_atencion.'/tratamientos', ['descripcion' => 'No autorizado'])->assertForbidden();
    }

    public function test_cu09_api_conserva_datos_y_exige_atencion_del_paciente(): void
    {
        $this->ingresar('VETERINARIO');
        $a = $this->clinica();
        $this->postJson('/api/v1/tratamientos', ['id_atencion' => $a->id_atencion, 'id_paciente' => $a->id_paciente, 'descripcion' => 'Tratamiento API', 'via_administracion' => 'Tópica', 'duracion_dias' => 4])->assertSuccessful()->assertJsonPath('data.viaAdministracion', 'Tópica');
        $this->postJson('/api/v1/tratamientos', ['id_atencion' => $a->id_atencion, 'id_paciente' => Paciente::factory()->create()->id_paciente, 'descripcion' => 'No corresponde'])->assertUnprocessable();
    }

    public function test_cu11_cirugia_control_y_ficha_guardan_responsable_notas_y_medicacion(): void
    {
        $this->ingresar('VETERINARIO');
        [$p,$prof] = $this->agenda();
        $this->post('/cirugias', ['id_paciente' => $p->id_paciente, 'tipo_cirugia' => 'Procedimiento de demostración', 'fecha_programada' => '2026-11-01 08:00:00', 'riesgo_asa' => 'ASA I', 'id_cirujano' => $prof->id_persona, 'medicamentos_administrados' => 'Medicación quirúrgica de prueba'])->assertRedirect();
        $c = Cirugia::firstOrFail();
        $this->post('/cirugias/'.$c->id_procedimiento.'/controles', ['fecha_control' => '2026-11-01 10:00:00', 'estado_herida' => 'Limpia', 'evolucion' => 'FAVORABLE', 'id_profesional' => $prof->id_persona, 'observaciones' => 'Observación guardada', 'medicamentos_administrados' => 'Medicación del control', 'proximo_control' => '2026-11-03'])->assertRedirect();
        $control = ControlCirugia::firstOrFail();
        $this->assertSame('Observación guardada', $control->observaciones);
        $this->get('/cirugias/'.$c->id_procedimiento)->assertOk()->assertSee('Medicación del control')->assertSee('Observación guardada')->assertSee('/controles/'.$control->id_control, false);
        $this->get('/cirugias')->assertOk()->assertSee('Consultar antecedentes');
    }

    public function test_cu11_rechaza_responsable_inactivo_y_proximo_control_anterior(): void
    {
        $this->ingresar('VETERINARIO');
        [$p,$prof] = $this->agenda();
        $prof->update(['estado' => 'INACTIVO']);
        $this->post('/cirugias', ['id_paciente' => $p->id_paciente, 'tipo_cirugia' => 'Prueba', 'fecha_programada' => '2026-11-01 08:00:00', 'riesgo_asa' => 'ASA I', 'id_cirujano' => $prof->id_persona])->assertSessionHasErrors('id_cirujano');
        $this->assertDatabaseCount('cirugias', 0);
    }

    public function test_cu14_consulta_filtra_servicios_turnos_y_bloqueos_sin_consultas_por_slot(): void
    {
        $this->ingresar('RECEPCION');
        [$p,$prof,$s] = $this->agenda();
        HorarioProfesional::where('id_profesional', $prof->id_persona)->update(['hora_fin' => '16:00']);
        BloqueoAgenda::create(['id_profesional' => $prof->id_persona, 'fecha_hora_inicio' => '2026-11-02 08:00:00', 'fecha_hora_fin' => '2026-11-02 09:00:00', 'motivo' => 'Prueba']);
        Cita::factory()->create([
            'id_paciente' => $p->id_paciente, 'id_profesional' => $prof->id_persona, 'estado' => 'CONFIRMADA',
            'fecha_hora_inicio' => '2026-11-02 10:00:00', 'fecha_hora_fin' => '2026-11-02 11:00:00',
        ]);
        $param = ['fecha' => '2026-11-02', 'id_paciente' => $p->id_paciente, 'id_profesional' => $prof->id_persona, 'servicios' => [$s->id_servicio]];
        DB::enableQueryLog();
        $r = $this->getJson('/citas/disponibilidad?'.http_build_query($param))->assertOk()->assertJsonPath('duracion_minutos', 30);
        $this->assertSame('09:00', $r->json('profesionales.0.slots.0.hora'));
        $horas = array_column($r->json('slots'), 'hora');
        $this->assertContains('09:30', $horas);
        $this->assertNotContains('09:45', $horas);
        $this->assertNotContains('10:00', $horas);
        $this->assertContains('11:00', $horas);
        $this->assertSame('15:30', end($horas));
        $this->assertLessThan(65, count(DB::getQueryLog()));
        DB::disableQueryLog();
        $this->get('/citas/disponibilidad?'.http_build_query($param))->assertOk()->assertSee('09:00 - 09:30')->assertSee('nuevo=1', false);
        $this->get(route('citas.index', $param + ['nuevo' => 1, 'hora' => '09:00']))
            ->assertOk()->assertSee('id="hora-nueva-cita"', false)->assertSee('data-hora-inicial="09:00"', false);
        $prof->servicios()->detach();
        $this->getJson('/citas/disponibilidad?'.http_build_query($param))->assertOk()->assertJsonPath('profesionales', []);
    }

    public function test_cu14_guardado_revalida_espacio_y_habilitacion(): void
    {
        $this->ingresar('RECEPCION');
        [$p,$prof,$s] = $this->agenda();
        $v = ['id_paciente' => $p->id_paciente, 'id_profesional' => $prof->id_persona, 'id_servicio' => [$s->id_servicio], 'fecha' => '2026-11-02', 'hora' => '09:00'];
        $this->post('/citas', $v)->assertRedirect()->assertSessionHasNoErrors();
        $this->from('/citas')->post('/citas', $v)->assertSessionHasErrors('fecha_hora')
            ->assertSessionHas('error_al_agendar_cita', true);
        $this->get('/citas')->assertOk()->assertSee('El intervalo no está disponible')
            ->assertSee('data-hora-inicial="09:00"', false);
        $this->assertDatabaseCount('citas', 1);
        $prof->servicios()->detach();
        $v['hora'] = '10:00';
        $this->post('/citas', $v)->assertSessionHasErrors('id_profesional');
        $this->assertDatabaseCount('citas', 1);
    }

    public function test_al_agendar_en_un_turno_nocturno_la_cita_aparece_en_la_agenda_del_dia(): void
    {
        $this->ingresar('RECEPCION');
        [$paciente, $profesional, $servicio] = $this->agenda();
        HorarioProfesional::where('id_profesional', $profesional->id_persona)->update(['hora_fin' => '21:00']);

        $respuesta = $this->post(route('citas.store'), [
            'id_paciente' => $paciente->id_paciente,
            'id_profesional' => $profesional->id_persona,
            'id_servicio' => [$servicio->id_servicio],
            'fecha' => '2026-11-02',
            'hora' => '19:30',
        ])->assertSessionHasNoErrors();
        $cita = Cita::sole();
        $url = route('citas.index', ['fecha' => '2026-11-02']);
        $respuesta->assertRedirect($url.'#cita-'.$cita->id_cita);
        $this->get($url)->assertOk()
            ->assertSee('Cita #'.$cita->id_cita.' agendada para el 02/11/2026 a las 19:30')
            ->assertSee('id="cita-'.$cita->id_cita.'"', false);
    }

    public function test_superadministrador_con_otro_rol_conserva_acceso_a_operaciones_administrativas(): void
    {
        $usuario = $this->ingresar('VETERINARIO');
        $super = Rol::create(['nombre' => 'SUPER_ADMIN', 'estado' => 'ACTIVO', 'permisos_configurados' => true]);
        $usuario->roles()->attach($super->id_rol);

        $this->assertSame('SUPER_ADMIN', $usuario->rol_principal);
        $this->withSession(['demo_role' => 'VETERINARIO']);
        $this->get(route('usuarios.auditoria'))->assertOk();
        $this->get(route('caja.cierre'))->assertOk();
        $this->get(route('inventario.productos.create'))->assertOk();

        $cita = Cita::factory()->create([
            'estado' => 'CONFIRMADA',
            'fecha_hora_inicio' => now()->subHour(),
            'fecha_hora_fin' => now(),
        ]);
        $this->get(route('citas.index', ['vista' => 'lista']))->assertOk()->assertSee('Marcar inasistencia');
        $this->post(route('citas.cambiar-estado', $cita->id_cita), ['estado' => 'INASISTENCIA'])->assertSessionHas('success');
        $this->assertSame('INASISTENCIA', $cita->fresh()->estado);

        $super->update(['estado' => 'INACTIVO']);
        $this->assertFalse($usuario->hasPermission('CERRAR_CAJA'));
        $this->get(route('usuarios.auditoria'))->assertForbidden();
    }

    public function test_cu36_solo_registra_una_inasistencia_tras_terminar_la_cita(): void
    {
        $this->ingresar('RECEPCION');
        $datos = [
            'fecha_hora_inicio' => now()->subHour(),
            'fecha_hora_fin' => now(),
            'estado' => 'CONFIRMADA',
        ];
        $vencida = Cita::factory()->create($datos);
        $enCurso = Cita::factory()->create(['fecha_hora_fin' => now()->addMinute()] + $datos);
        $accion = fn (Cita $cita) => route('citas.cambiar-estado', $cita->id_cita);
        $formulario = fn (Cita $cita) => 'action="'.$accion($cita).'" method="POST">';

        foreach (['dia', 'lista'] as $vista) {
            $agenda = $this->get(route('citas.index', ['vista' => $vista]))->assertOk();
            $html = $agenda->getContent();
            $input = '<input type="hidden" name="estado" value="INASISTENCIA">';
            $this->assertMatchesRegularExpression('~'.preg_quote($formulario($vencida), '~').'(?:(?!</form>).)*'.preg_quote($input, '~').'~s', $html);
            $this->assertDoesNotMatchRegularExpression('~'.preg_quote($formulario($enCurso), '~').'(?:(?!</form>).)*'.preg_quote($input, '~').'~s', $html);
        }

        $this->post($accion($enCurso), ['estado' => 'INASISTENCIA'])->assertSessionHasErrors('estado');
        $this->assertSame('CONFIRMADA', $enCurso->fresh()->estado);
        $this->post($accion($vencida), ['estado' => 'INASISTENCIA'])->assertSessionHas('success');
        $this->assertSame('INASISTENCIA', $vencida->fresh()->estado);
        $this->post($accion($vencida), ['estado' => 'INASISTENCIA'])->assertSessionHasErrors('estado');

        foreach (['CANCELADA', 'COMPLETADA', 'ATENDIDA', 'EN_ATENCION', 'NO_ASISTIO'] as $estado) {
            $cita = Cita::factory()->create(['estado' => $estado] + $datos);
            $this->post($accion($cita), ['estado' => 'INASISTENCIA'])->assertSessionHasErrors('estado');
            $this->assertSame($estado, $cita->fresh()->estado);
        }

        $otraCita = Cita::factory()->create($datos);
        $this->ingresar('VETERINARIO');
        $this->post($accion($otraCita), ['estado' => 'INASISTENCIA'])->assertForbidden();
        $this->assertSame('CONFIRMADA', $otraCita->fresh()->estado);
    }

    public function test_cu15_recepcion_registra_una_atencion_sin_cita_y_veterinario_continua(): void
    {
        $this->ingresar('RECEPCION');
        [$p,$prof,$s] = $this->agenda();
        $this->get('/atenciones/urgente')->assertOk()->assertSee('motivo_urgencia');
        $this->post('/atenciones/urgente', ['id_paciente' => $p->id_paciente, 'id_profesional' => $prof->id_persona, 'id_servicio' => $s->id_servicio, 'motivo_urgencia' => 'Ingreso administrativo de prueba'])->assertRedirect();
        $a = Atencion::firstOrFail();
        $this->assertNull($a->id_cita);
        $this->assertTrue((bool) $a->es_urgencia);
        $this->assertDatabaseCount('citas', 0);
        $this->assertDatabaseCount('atencion_servicios', 1);
        $this->assertDatabaseCount('atencion_veterinarias', 0);
        $this->ingresar('VETERINARIO');
        $this->get('/atenciones/'.$a->id_atencion)->assertOk()->assertSee('Iniciar atención clínica');
        $this->post('/atenciones/'.$a->id_atencion.'/iniciar-clinica')->assertRedirect();
        $this->assertDatabaseCount('atencion_veterinarias', 1);
        $this->assertDatabaseCount('atencion_servicios', 1);
    }

    public function test_cu15_compatibilidad_agenda_y_rechazo_de_datos_clinicos(): void
    {
        $this->ingresar('RECEPCION');
        [$p,$prof,$s] = $this->agenda();
        $v = ['id_paciente' => $p->id_paciente, 'id_profesional' => $prof->id_persona, 'id_servicio' => $s->id_servicio, 'motivo_urgencia' => 'Prueba', 'anamnesis' => 'Dato médico no permitido'];
        $this->post('/atenciones/urgente', $v)->assertSessionHasErrors('motivo_urgencia');
        unset($v['anamnesis']);
        $this->post('/citas/urgente', $v)->assertRedirect();
        $this->assertDatabaseCount('citas', 0);
        $this->assertDatabaseCount('atenciones', 1);
    }

    public function test_cu16_cobro_descuento_idempotencia_y_anulacion_restituyen_saldo(): void
    {
        $this->ingresar('RECEPCION');
        $a = $this->clinica();
        $v = $this->cobro($a, ['descuento' => '10.00', 'motivo_descuento' => 'Descuento de demostración']);
        $this->post('/caja/cobro', $v)->assertSessionHasErrors('descuento');
        $this->assertDatabaseCount('pagos', 0);
        $this->assertEquals(100, $a->fresh()->total_final);

        $this->ingresar('ADMIN');

        $this->post('/caja/cobro', $v)->assertRedirect()->assertSessionHasNoErrors();
        $this->post('/caja/cobro', $v)->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('pagos', 1);
        $this->assertEquals(50, $a->fresh()->saldo_pendiente);
        $pago = Pago::firstOrFail();
        $this->post('/caja/pagos/'.$pago->id_pago.'/anular', ['motivo' => 'Anulación de demostración'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertEquals(100, $a->fresh()->saldo_pendiente);
        $this->post('/caja/pagos/'.$pago->id_pago.'/anular', ['motivo' => 'Segundo intento'])->assertRedirect();
        $this->assertEquals(100, $a->fresh()->total_final);
    }

    public function test_cu16_rechaza_metodo_inactivo_cobro_sin_propietario_y_exceso(): void
    {
        $this->ingresar('RECEPCION');
        $a = $this->clinica();
        $v = $this->cobro($a, ['monto' => '100.01']);
        $this->post('/caja/cobro', $v)->assertSessionHasErrors('monto');
        MetodoPago::whereKey($v['id_metodo_pago'])->update(['estado' => 'INACTIVO']);
        $this->post('/caja/cobro', $v)->assertSessionHasErrors('id_metodo_pago');
        $this->post('/caja/cobro', ['monto' => '10', 'id_metodo_pago' => $v['id_metodo_pago']])->assertSessionHasErrors('id_propietario');
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_cu16_formulario_busqueda_y_consulta_historial_de_abonos(): void
    {
        $this->ingresar('RECEPCION');
        $a = $this->clinica();
        $this->get('/caja/cobro?id_atencion='.$a->id_atencion)->assertOk()->assertSee('clave_operacion')->assertSee('Importe antes de descuentos registrados');
        $this->get('/caja/cobro?buscar_atencion='.$a->id_atencion)->assertOk();
    }

    public function test_cu18_cierra_solo_intervalo_y_efectivo_no_incluye_qr(): void
    {
        $u = $this->ingresar('ADMIN');
        $a = $this->clinica();
        Carbon::setTestNow(Carbon::parse('2026-11-01 09:00:00', 'America/La_Paz'));
        $this->post('/caja/cobro', $this->cobro($a))->assertRedirect();
        $fuera = $this->clinica();
        Carbon::setTestNow(Carbon::parse('2026-11-01 11:00:00', 'America/La_Paz'));
        $this->post('/caja/cobro', $this->cobro($fuera))->assertRedirect();
        Carbon::setTestNow(Carbon::parse('2026-11-01 12:00:00', 'America/La_Paz'));
        $periodo = ['desde' => '2026-11-01 08:00:00', 'hasta' => '2026-11-01 10:00:00'];
        $this->get('/caja/cierre?'.http_build_query($periodo))->assertOk()->assertSee('40.00');
        $r = app(CierrePeriodo::class)->resumen($periodo);
        $this->post('/caja/cierre', $periodo + ['huella' => $r['huella'], 'efectivo_contado' => '40.00'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseCount('cierre_cajas', 1);
        $this->assertEquals(1, Pago::whereNotNull('id_cierre')->count());
        $this->assertEquals(1, Pago::whereNull('id_cierre')->count());
        $this->get('/caja/cierres/1')->assertOk()->assertSee('40.00')->assertSee('Imprimir cierre');
        $this->post('/caja/cierre', $periodo + ['huella' => $r['huella'], 'efectivo_contado' => '40.00'])->assertSessionHasErrors('desde');
    }

    public function test_cu18_rechaza_diferencia_cambio_de_movimientos_y_recepcion(): void
    {
        $this->ingresar('ADMIN');
        $a = $this->clinica();
        Carbon::setTestNow(Carbon::parse('2026-11-01 09:00:00', 'America/La_Paz'));
        $this->post('/caja/cobro', $this->cobro($a))->assertRedirect();
        Carbon::setTestNow(Carbon::parse('2026-11-01 12:00:00', 'America/La_Paz'));
        $p = ['desde' => '2026-11-01 08:00:00', 'hasta' => '2026-11-01 10:00:00'];
        $r = app(CierrePeriodo::class)->resumen($p);
        $this->post('/caja/cierre', $p + ['huella' => $r['huella'], 'efectivo_contado' => '39.00'])->assertSessionHasErrors('efectivo_contado');
        DetallePago::query()->update(['monto' => '41.00']);
        $this->post('/caja/cierre', $p + ['huella' => $r['huella'], 'efectivo_contado' => '41.00'])->assertSessionHasErrors('huella');
        $this->assertDatabaseCount('cierre_cajas', 0);
        $this->ingresar('RECEPCION');
        $this->get('/caja/cierre')->assertForbidden();
        $this->postJson('/api/v1/cierre_cajas', ['total_registrado' => 99999])->assertForbidden();
    }

    public function test_cu18_qr_no_se_cuenta_como_efectivo_y_api_no_modifica_contabilidad(): void
    {
        $this->ingresar('ADMIN');
        $a = $this->clinica();
        $qr = MetodoPago::create(['nombre' => 'QR', 'estado' => 'ACTIVO']);
        Carbon::setTestNow(Carbon::parse('2026-11-01 09:00:00', 'America/La_Paz'));
        $this->post('/caja/cobro', $this->cobro($a, ['id_metodo_pago' => $qr->id_metodo_pago]))->assertRedirect();
        Carbon::setTestNow(Carbon::parse('2026-11-01 12:00:00', 'America/La_Paz'));
        $p = ['desde' => '2026-11-01 08:00:00', 'hasta' => '2026-11-01 10:00:00'];
        $r = app(CierrePeriodo::class)->resumen($p);
        $this->assertEquals(0, $r['efectivo']);
        $this->assertEquals(4000, $r['ingresos']);
        $this->post('/caja/cierre', $p + ['huella' => $r['huella'], 'efectivo_contado' => '0.00'])->assertRedirect()->assertSessionHasNoErrors();
        $this->putJson('/api/v1/pagos/'.Pago::first()->id_pago, ['observaciones' => 'Cambio'])->assertForbidden();
        $this->deleteJson('/api/v1/cierre_cajas/'.CierreCaja::sole()->getKey())->assertForbidden();
    }

    public function test_cu28_recepcion_consulta_pero_no_modifica_asignaciones(): void
    {
        $this->ingresar('RECEPCION');
        [$p,$prof,$s] = $this->agenda();
        $this->get('/profesionales/'.$prof->id_persona)->assertOk();
        $this->put('/profesionales/'.$prof->id_persona.'/servicios', ['servicios' => []])->assertForbidden();
        $this->assertEquals(1, $prof->servicios()->count());
        $this->ingresar('ADMIN');
        $this->put('/profesionales/'.$prof->id_persona.'/servicios', ['servicios' => [999999]])->assertSessionHasErrors();
        $this->assertEquals(1, $prof->servicios()->count());
        $this->put('/profesionales/'.$prof->id_persona.'/servicios', [])->assertRedirect();
        $this->assertEquals(0, $prof->servicios()->count());
    }

    public function test_cu29_edita_y_rechaza_reducir_turno_con_cita_futura(): void
    {
        $this->ingresar('ADMIN');
        [$p,$prof,$s] = $this->agenda();
        $h = $prof->horarios()->firstOrFail();
        Cita::factory()->create(['id_paciente' => $p->id_paciente, 'id_profesional' => $prof->id_persona, 'fecha_hora_inicio' => '2026-11-02 09:00:00', 'fecha_hora_fin' => '2026-11-02 09:30:00', 'estado' => 'CONFIRMADA']);
        $this->put('/profesionales/horario/'.$h->id_horario, ['hora_fin' => '09:00'])->assertSessionHasErrors('hora_inicio');
        $this->assertStringStartsWith('12:00', $h->fresh()->hora_fin);
        $this->put('/profesionales/horario/'.$h->id_horario, ['hora_fin' => '13:00'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertStringStartsWith('13:00', $h->fresh()->hora_fin);
        $this->delete('/profesionales/horario/'.$h->id_horario)->assertSessionHasErrors('hora_inicio');
        $this->assertDatabaseCount('horario_profesionales', 1);
    }

    public function test_cu30_bloqueos_web_y_api_rechazan_cruces_citas_e_inactivos(): void
    {
        $this->ingresar('RECEPCION');
        [$p,$prof,$s] = $this->agenda();
        $v = ['id_profesional' => $prof->id_persona, 'fecha_hora_inicio' => '2026-11-03 08:00:00', 'fecha_hora_fin' => '2026-11-04 18:00:00', 'motivo' => 'Ausencia de prueba'];
        $this->post('/citas/bloqueos', $v)->assertRedirect()->assertSessionHasNoErrors();
        $b = BloqueoAgenda::firstOrFail();
        $this->postJson('/api/v1/bloqueo_agendas', $v)->assertUnprocessable();
        $this->put('/citas/bloqueos/'.$b->id_bloqueo, ['fecha_hora_fin' => '2026-11-05 18:00:00'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertStringStartsWith('2026-11-05', (string) $b->fresh()->fecha_hora_fin);
        Cita::factory()->create(['id_paciente' => $p->id_paciente, 'id_profesional' => $prof->id_persona, 'fecha_hora_inicio' => '2026-11-02 09:00:00', 'fecha_hora_fin' => '2026-11-02 09:30:00', 'estado' => 'CONFIRMADA']);
        $this->postJson('/api/v1/bloqueo_agendas', array_replace($v, ['fecha_hora_inicio' => '2026-11-02 08:00:00', 'fecha_hora_fin' => '2026-11-02 10:00:00']))->assertUnprocessable();
        $prof->update(['estado' => 'INACTIVO']);
        $this->putJson('/api/v1/bloqueo_agendas/'.$b->id_bloqueo, ['motivo' => 'Modificación'])->assertUnprocessable();
    }

    public function test_estados_admiten_status_y_value_tiene_prioridad(): void
    {
        $this->assertStringContainsString('Activo', Blade::render('<x-state-badge status="ACTIVO" />'));
        $this->assertStringContainsString('Inactivo', Blade::render('<x-state-badge status="ACTIVO" value="INACTIVO" />'));
    }

    public function test_cu04_un_mismo_permiso_puede_asignarse_a_varios_roles(): void
    {
        $this->ingresar('SUPER_ADMIN');
        $a = Rol::create(['nombre' => 'EQUIPO_A', 'estado' => 'ACTIVO']);
        $b = Rol::create(['nombre' => 'EQUIPO_B', 'estado' => 'ACTIVO']);
        $id = Permiso::where('codigo', 'VER_CAJA')->value('id_permiso');
        $this->post('/roles/permisos', ['roles_incluidos' => [$a->id_rol, $b->id_rol], 'permisos' => [$a->id_rol => [$id], $b->id_rol => [$id]]])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertSame(1, $a->permisos()->count());
        $this->assertSame(1, $b->permisos()->count());
    }

    public function test_cu30_datetime_local_se_normaliza_y_se_respeta_en_consulta(): void
    {
        $this->ingresar('RECEPCION');
        [$p,$prof,$s] = $this->agenda();
        $this->post('/citas/bloqueos',['id_profesional' => $prof->id_persona, 'fecha_hora_inicio' => '2026-11-02T08:00', 'fecha_hora_fin' => '2026-11-02T09:00', 'motivo' => 'Entrada HTML'])->assertRedirect()->assertSessionHasNoErrors();
        $this->assertDatabaseHas('bloqueo_agendas',['fecha_hora_inicio' => '2026-11-02 08:00:00']);
        $r = $this->getJson('/citas/disponibilidad?'.http_build_query(['fecha' => '2026-11-02', 'id_paciente' => $p->id_paciente, 'servicios' => [$s->id_servicio]]))->assertOk();
        $this->assertSame('09:00',$r->json('profesionales.0.slots.0.hora'));
    }
}
