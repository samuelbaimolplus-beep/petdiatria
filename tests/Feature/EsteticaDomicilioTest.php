<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Permiso;
use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\AgendaAtencion\Services\AgendaCitas;
use App\Modulos\AgendaAtencion\Services\CancelarCita;
use App\Modulos\ClientesMascotas\Models\Especie;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Raza;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use App\Modulos\ServiciosEspeciales\Models\Vehiculo;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use Carbon\Carbon;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class EsteticaDomicilioTest extends TestCase
{
    use RefreshDatabase;

    protected function beforeRefreshingDatabase(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('Ejecutar con phpunit.pgsql.xml; esta prueba requiere PostgreSQL.');
        }
    }

    private function ingresar(string $rol = 'SUPER_ADMIN', ?int $persona = null): Usuario
    {
        $usuario = Usuario::factory()->create(array_filter(['estado' => 'ACTIVO', 'id_persona' => $persona]));
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => $rol])->getKey());
        $this->actingAs($usuario)->withSession(['auth_password_hash' => $usuario->password_hash]);

        return $usuario;
    }

    private function datos(): array
    {
        $especie = Especie::firstOrCreate(['nombre' => 'Perro']);
        $raza = Raza::factory()->create(['id_especie' => $especie->getKey()]);
        $paciente = Paciente::factory()->create(['estado' => 'ACTIVO', 'id_raza' => $raza->getKey()]);
        $profesional = Profesional::factory()->create(['estado' => 'ACTIVO']);
        $servicio = Servicio::factory()->create(['estado' => 'ACTIVO', 'categoria' => 'ESTETICA', 'disponible_domicilio' => true]);
        $profesional->servicios()->attach($servicio);
        $inicio = Carbon::tomorrow()->setTime(10, 0);
        $profesional->horarios()->create(['dia_semana' => $inicio->dayOfWeekIso, 'hora_inicio' => '08:00', 'hora_fin' => '18:00', 'estado' => 'ACTIVO']);
        TiempoEstimado::factory()->create(['id_servicio' => $servicio->getKey(), 'id_especie' => $paciente->raza->id_especie, 'peso_min' => null, 'peso_max' => null, 'duracion_minutos' => 75]);
        $unidad = Vehiculo::create(['placa' => 'DOM-123', 'modelo' => 'Estética móvil', 'estado' => 'DISPONIBLE']);

        return ['id_paciente' => $paciente->getKey(), 'id_profesional' => $profesional->getKey(), 'id_vehiculo' => $unidad->getKey(), 'fecha' => $inicio->toDateString(), 'hora' => '10:00', 'direccion' => 'Domicilio de prueba', 'servicios' => [$servicio->getKey()]];
    }

    private function solicitud(?string $estado = 'PENDIENTE'): ServicioDomicilio
    {
        $cita = Cita::factory()->create(['estado' => 'CONFIRMADA', 'origen' => 'DOMICILIO']);

        return ServicioDomicilio::create(['id_cita' => $cita->getKey(), 'estado' => $estado, 'direccion' => 'Domicilio']);
    }

    public function test_registra_relaciones_y_duracion_y_muestra_solo_estetica_habilitada(): void
    {
        $this->ingresar();
        $datos = $this->datos();
        Servicio::factory()->create(['nombre' => 'Consulta clínica excluida', 'categoria' => 'VETERINARIA', 'estado' => 'ACTIVO', 'disponible_domicilio' => true]);
        $this->get(route('domicilios.create'))->assertOk()->assertDontSee('Consulta clínica excluida');
        $this->post(route('domicilios.store'), $datos)->assertSessionHasNoErrors()->assertRedirect(route('domicilios.index'))
            ->assertSessionHas('success', fn ($mensaje) => str_contains($mensaje, 'Duración: 75 minutos.'));
        $solicitud = ServicioDomicilio::sole();
        $this->assertSame('PENDIENTE', $solicitud->estado);
        $this->assertEquals($datos['id_vehiculo'], $solicitud->id_vehiculo);
        $this->assertEquals(75, $solicitud->cita->fecha_hora_inicio->diffInMinutes($solicitud->cita->fecha_hora_fin));
        $this->assertDatabaseHas('detalle_citas', ['id_cita' => $solicitud->id_cita, 'id_servicio' => $datos['servicios'][0], 'tiempo_estimado_minutos' => 75]);
        $this->get(route('domicilios.index'))->assertOk()->assertSee('Iniciar desplazamiento')->assertDontSee('Finalizar servicio');
    }

    public function test_flujo_completo_llegada_e_inicio_no_completan_cita_ni_requieren_pago(): void
    {
        $this->ingresar();
        $solicitud = $this->solicitud();
        foreach (['EN_RUTA' => 'CONFIRMADA', 'EN_DOMICILIO' => 'CONFIRMADA', 'EN_ATENCION' => 'EN_ATENCION', 'COMPLETADO' => 'COMPLETADA'] as $estado => $cita) {
            $this->post(route('domicilios.cambiar-estado', $solicitud), ['estado' => $estado])->assertSessionHasNoErrors();
            $this->assertSame($estado, $solicitud->fresh()->estado);
            $this->assertSame($cita, $solicitud->cita()->first()->estado);
            $this->get(route('domicilios.index'))->assertOk();
        }
        $this->assertDatabaseCount('pagos', 0);
        $this->post(route('domicilios.cambiar-estado', $solicitud), ['estado' => 'CANCELADO'])->assertSessionHasErrors('estado');
        $this->assertSame('COMPLETADA', $solicitud->cita()->first()->estado);
    }

    public function test_respuesta_json_informa_la_duracion_calculada(): void
    {
        $this->ingresar();
        $datos = $this->datos();

        $respuesta = $this->postJson(route('domicilios.store'), $datos)->assertCreated();

        $solicitud = ServicioDomicilio::sole();
        $respuesta->assertJsonPath('id', $solicitud->getKey())
            ->assertJsonPath('message', "Servicio de estética a domicilio #{$solicitud->getKey()} programado con éxito. Duración: 75 minutos.");
        $this->assertSame('PENDIENTE', $solicitud->estado);
        $this->assertSame('11:15', $solicitud->cita->fecha_hora_fin->format('H:i'));
    }

    public function test_listado_comparte_la_consulta_de_atenciones_y_muestra_el_costo_en_bolivianos(): void
    {
        $this->ingresar();
        $solicitud = $this->solicitud('EN_DOMICILIO');
        $solicitud->update(['costo_domicilio' => 25]);
        Atencion::factory()->create([
            'id_cita' => $solicitud->id_cita, 'id_paciente' => $solicitud->cita->id_paciente, 'estado' => 'PENDIENTE',
        ]);
        foreach (range(1, 3) as $numero) {
            $this->solicitud();
        }
        DB::enableQueryLog();
        DB::flushQueryLog();

        $respuesta = $this->get(route('domicilios.index'))->assertOk();

        $consultasAtenciones = collect(DB::getQueryLog())->filter(fn ($consulta) => str_contains($consulta['query'], 'from "atenciones"'));
        DB::disableQueryLog();
        $respuesta->assertSee('Ver atención y cierre')->assertSee('Bs. 25.00');
        $this->assertLessThanOrEqual(2, $consultasAtenciones->count(), 'El listado debe compartir la consulta de atenciones entre todas las visitas.');
    }

    public function test_rechaza_saltos_retrocesos_y_repeticiones_sin_cambios_parciales(): void
    {
        $this->ingresar();
        $solicitud = $this->solicitud();
        foreach (['COMPLETADO', 'EN_ATENCION', 'EN_DOMICILIO', 'PENDIENTE'] as $estado) {
            $this->post(route('domicilios.cambiar-estado', $solicitud), ['estado' => $estado])->assertSessionHasErrors('estado');
            $this->assertSame('PENDIENTE', $solicitud->fresh()->estado);
            $this->assertSame('CONFIRMADA', $solicitud->cita()->first()->estado);
        }
        $this->post(route('domicilios.cambiar-estado', $solicitud), ['estado' => 'EN_RUTA'])->assertSessionHasNoErrors();
        $this->post(route('domicilios.cambiar-estado', $solicitud), ['estado' => 'EN_RUTA'])->assertSessionHasErrors('estado');
    }

    public function test_cancela_desde_cualquier_paso_y_no_reabre(): void
    {
        $this->ingresar();
        foreach (ServicioDomicilio::ACTIVOS as $estado) {
            $solicitud = $this->solicitud($estado);
            $this->post(route('domicilios.cambiar-estado', $solicitud), ['estado' => 'CANCELADO'])->assertSessionHasNoErrors();
            $this->assertSame('CANCELADA', $solicitud->cita()->first()->estado);
            $this->post(route('domicilios.cambiar-estado', $solicitud), ['estado' => 'EN_RUTA'])->assertSessionHasErrors('estado');
            $this->assertSame('CANCELADO', $solicitud->fresh()->estado);
        }
    }

    public function test_cancelacion_desde_agenda_incluye_llegada_atencion_y_estado_historico_nulo(): void
    {
        foreach (['EN_DOMICILIO', 'EN_ATENCION', null] as $estado) {
            $solicitud = $this->solicitud($estado);
            $this->assertTrue(app(CancelarCita::class)->ejecutar($solicitud->cita, 'Cancelación solicitada'));
            $this->assertSame('CANCELADO', $solicitud->fresh()->estado);
        }
    }

    public function test_historicos_nulos_se_inician_y_completados_no_se_reescriben(): void
    {
        $this->ingresar();
        $antigua = $this->solicitud(null);
        $this->post(route('domicilios.cambiar-estado', $antigua), ['estado' => 'EN_RUTA'])->assertSessionHasNoErrors();
        $cerrada = $this->solicitud('COMPLETADO');
        $this->post(route('domicilios.cambiar-estado', $cerrada), ['estado' => 'COMPLETADO'])->assertSessionHasErrors('estado');
        $this->assertSame('COMPLETADO', $cerrada->fresh()->estado);
        $this->assertSame('CONFIRMADA', $cerrada->cita()->first()->estado);
    }

    public function test_personal_operativo_solo_consulta_y_actualiza_sus_asignaciones(): void
    {
        $propia = $this->solicitud();
        $ajena = $this->solicitud();
        $this->ingresar('TRANSPORTE', $propia->cita->id_profesional);
        $this->get(route('domicilios.index', ['todos' => 1]))->assertOk()->assertViewHas('solicitudes', fn ($s) => $s->count() === 1 && $s->first()->is($propia));
        $this->post(route('domicilios.cambiar-estado', $propia), ['estado' => 'EN_RUTA'])->assertSessionHasNoErrors();
        $this->post(route('domicilios.cambiar-estado', $ajena), ['estado' => 'EN_RUTA'])->assertForbidden();
        $this->get(route('domicilios.create'))->assertForbidden();
        $this->post(route('domicilios.store'), [])->assertForbidden();
        $this->getJson('/api/v1/servicio_domicilios/'.$ajena->getKey())->assertForbidden();
        $this->ingresar('SPA');
        $this->post(route('domicilios.cambiar-estado', $propia), ['estado' => 'EN_DOMICILIO'])->assertForbidden();
    }

    public function test_rechaza_profesional_ocupado_fuera_de_turno_o_sin_servicios_y_categoria_clinica(): void
    {
        $this->ingresar();
        $datos = $this->datos();
        $this->post(route('domicilios.store'), array_replace($datos, ['hora' => '17:00']))->assertSessionHasErrors('fecha_hora');
        $this->post(route('domicilios.store'), $datos)->assertSessionHasNoErrors();
        $this->post(route('domicilios.store'), $datos)->assertSessionHasErrors('fecha_hora');
        $this->assertDatabaseCount('servicio_domicilios', 1);
        Servicio::findOrFail($datos['servicios'][0])->update(['categoria' => 'VETERINARIA']);
        $this->post(route('domicilios.store'), array_replace($datos, ['hora' => '12:00']))->assertSessionHasErrors('servicios.0');
        Servicio::findOrFail($datos['servicios'][0])->update(['categoria' => 'ESTETICA']);
        Profesional::findOrFail($datos['id_profesional'])->servicios()->detach();
        $this->post(route('domicilios.store'), array_replace($datos, ['hora' => '12:00']))->assertSessionHasErrors('servicios');
        $this->assertDatabaseCount('citas', 1);
    }

    public function test_unidad_ocupada_en_todos_los_pasos_y_liberada_al_cancelar(): void
    {
        $this->ingresar();
        $datos = $this->datos();
        $this->post(route('domicilios.store'), $datos)->assertSessionHasNoErrors();
        $solicitud = ServicioDomicilio::sole();
        $agenda = app(AgendaCitas::class);
        foreach ([null, 'PENDIENTE', 'EN_RUTA', 'EN_DOMICILIO', 'EN_ATENCION'] as $estado) {
            $solicitud->update(['estado' => $estado]);
            try {
                $agenda->reservar(null, $solicitud->cita->fecha_hora_inicio, $solicitud->cita->fecha_hora_fin, null, fn () => $this->fail('No debe guardar con unidad ocupada'), $datos['id_vehiculo']);
                $this->fail('Debe rechazar cruce de unidad');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('id_vehiculo', $e->errors());
            }
        }
        $this->post(route('domicilios.cambiar-estado', $solicitud), ['estado' => 'CANCELADO'])->assertSessionHasNoErrors();
        $this->assertTrue($agenda->reservar(null, $solicitud->cita->fecha_hora_inicio, $solicitud->cita->fecha_hora_fin, null, fn () => true, $datos['id_vehiculo']));
    }

    public function test_api_aplica_mismo_flujo_y_no_borra_historial_ni_permite_completar_desde_citas(): void
    {
        $this->ingresar();
        $datos = $this->datos();
        $this->postJson('/api/v1/servicio_domicilios', $datos)->assertSuccessful();
        $solicitud = ServicioDomicilio::sole();
        $this->putJson('/api/v1/servicio_domicilios/'.$solicitud->getKey(), ['estado' => 'COMPLETADO'])->assertUnprocessable();
        $this->putJson('/api/v1/citas/'.$solicitud->id_cita, ['estado' => 'COMPLETADA'])->assertUnprocessable();
        $this->post(route('citas.cambiar-estado', $solicitud->id_cita), ['estado' => 'COMPLETADA'])->assertSessionHasErrors('estado');
        $this->putJson('/api/v1/servicio_domicilios/'.$solicitud->getKey(), ['estado' => 'EN_RUTA'])->assertOk();
        $this->deleteJson('/api/v1/servicio_domicilios/'.$solicitud->getKey())->assertOk();
        $this->assertDatabaseCount('servicio_domicilios', 1);
        $this->assertSame('CANCELADA', $solicitud->cita()->first()->estado);
    }

    public function test_postgresql_admite_nuevos_estados_sin_migracion(): void
    {
        $this->assertSame('pgsql', DB::connection()->getDriverName());
        $columna = DB::selectOne("select data_type, character_maximum_length from information_schema.columns where table_name = 'servicio_domicilios' and column_name = 'estado'");
        $this->assertSame('character varying', $columna->data_type);
        $this->assertEquals(20, $columna->character_maximum_length);
        $solicitud = $this->solicitud('EN_DOMICILIO');
        $solicitud->update(['estado' => 'EN_ATENCION']);
        $this->assertSame('EN_ATENCION', $solicitud->fresh()->estado);
    }

    public function test_fallo_al_actualizar_cita_revierte_finalizacion_del_domicilio(): void
    {
        $usuario = $this->ingresar();
        $solicitud = $this->solicitud('EN_ATENCION');
        $solicitud->cita->update(['estado' => 'EN_ATENCION']);
        DB::statement("ALTER TABLE citas ADD CONSTRAINT prueba_fallo_cierre CHECK (estado <> 'COMPLETADA')");
        try {
            $solicitud->cambiarEstado('COMPLETADO', $usuario);
            $this->fail('Debe producirse el fallo controlado de escritura');
        } catch (QueryException) {
            $this->assertSame('EN_ATENCION', $solicitud->fresh()->estado);
            $this->assertSame('EN_ATENCION', $solicitud->cita()->first()->estado);
        }
    }

    public function test_reprograma_pendientes_sin_perder_duracion_y_rechaza_solicitudes_iniciadas_o_cerradas(): void
    {
        $this->ingresar();
        $datos = $this->datos();
        $this->post(route('domicilios.store'), $datos)->assertSessionHasNoErrors();
        $solicitud = ServicioDomicilio::sole();
        $cambios = ['fecha' => $datos['fecha'], 'hora' => '12:00', 'id_profesional' => $datos['id_profesional']];
        $this->post(route('citas.reprogramar', $solicitud->id_cita), $cambios)->assertSessionHasNoErrors();
        $this->assertSame('13:15', $solicitud->cita()->first()->fecha_hora_fin->format('H:i'));
        foreach (['EN_RUTA', 'EN_DOMICILIO', 'EN_ATENCION', 'COMPLETADO', 'CANCELADO'] as $estado) {
            $solicitud->update(['estado' => $estado]);
            $this->post(route('citas.reprogramar', $solicitud->id_cita), $cambios)->assertSessionHasErrors('estado');
            $this->assertSame($estado, $solicitud->fresh()->estado);
        }
    }

    public function test_agenda_rechaza_servicios_clinicos_a_domicilio_y_conserva_citas_presenciales(): void
    {
        $this->ingresar();
        $datos = $this->datos();
        Servicio::findOrFail($datos['servicios'][0])->update(['categoria' => 'VETERINARIA']);
        $cita = ['id_paciente' => $datos['id_paciente'], 'id_profesional' => $datos['id_profesional'], 'id_servicio' => $datos['servicios'], 'fecha' => $datos['fecha'], 'hora' => $datos['hora']];
        $this->post(route('citas.store'), $cita + ['es_domicilio' => 1, 'id_vehiculo' => $datos['id_vehiculo'], 'direccion_domicilio' => $datos['direccion']])->assertSessionHasErrors('id_servicio');
        $this->assertDatabaseCount('citas', 0);
        $this->post(route('citas.store'), $cita)->assertSessionHasNoErrors();
        $this->assertDatabaseCount('citas', 1);
        $this->assertDatabaseCount('servicio_domicilios', 0);
    }

    public function test_registrar_atencion_asociada_no_marca_la_cita_a_domicilio_como_atendida(): void
    {
        $this->ingresar();
        $datos = $this->datos();
        $this->post(route('domicilios.store'), $datos)->assertSessionHasNoErrors();
        $solicitud = ServicioDomicilio::sole();
        foreach (['EN_RUTA', 'EN_DOMICILIO', 'EN_ATENCION'] as $estado) {
            $this->post(route('domicilios.cambiar-estado', $solicitud), ['estado' => $estado])->assertSessionHasNoErrors();
        }
        $this->post(route('atenciones.store'), [
            'id_cita' => $solicitud->id_cita, 'id_paciente' => $datos['id_paciente'], 'id_profesional' => $datos['id_profesional'],
            'tipo_atencion' => 'ESTETICA', 'fecha_hora_inicio' => $datos['fecha'].' 10:00', 'estado' => 'EN_CURSO',
            'servicios' => [['id_servicio' => $datos['servicios'][0], 'cantidad' => 1]],
        ])->assertSessionHasNoErrors();
        $this->assertSame('EN_ATENCION', $solicitud->cita()->first()->estado);
        $this->assertSame('EN_ATENCION', $solicitud->fresh()->estado);
    }

    public function test_permiso_solo_lectura_no_autoriza_operaciones_ni_expone_asignaciones_ajenas(): void
    {
        $solicitud = $this->solicitud();
        $usuario = $this->ingresar('TRANSPORTE', $solicitud->cita->id_profesional);
        $rol = $usuario->roles()->sole();
        $rol->update(['permisos_configurados' => true]);
        $permiso = Permiso::firstOrCreate(['nombre' => 'VER_SERVICIO_DOMICILIO'], [
            'codigo' => 'VER_SERVICIO_DOMICILIO', 'modulo' => 'servicio_domicilio',
        ]);
        $rol->permisos()->sync([$permiso->getKey()]);
        $this->get(route('domicilios.index', ['todos' => 1]))->assertOk()->assertDontSee('Iniciar desplazamiento');
        $this->post(route('domicilios.cambiar-estado', $solicitud), ['estado' => 'EN_RUTA'])->assertForbidden();
        $this->assertSame('PENDIENTE', $solicitud->fresh()->estado);
    }

    public function test_citas_historicas_cerradas_no_admiten_reapertura_o_cancelacion(): void
    {
        $this->ingresar();
        foreach (['COMPLETADA', 'ATENDIDA', 'CANCELADA'] as $estado) {
            $solicitud = $this->solicitud('EN_RUTA');
            $solicitud->cita->update(['estado' => $estado]);
            $this->post(route('domicilios.cambiar-estado', $solicitud), ['estado' => 'EN_DOMICILIO'])->assertSessionHasErrors('estado');
            $this->assertSame('EN_RUTA', $solicitud->fresh()->estado);
            $this->assertSame($estado, $solicitud->cita()->first()->estado);
        }
    }
}
