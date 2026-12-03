<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Permiso;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\AtencionServicio;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Services\VoiceAppointmentQueryService;
use Carbon\CarbonImmutable;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\Http;
use Tests\TestCase;

class VoiceAppointmentQueryTest extends TestCase
{
    use RefreshDatabase;

    private function ingresar(string $rol = 'RECEPCION'): Usuario
    {
        $usuario = Usuario::factory()->create(['estado' => 'ACTIVO']);
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => $rol])->getKey());
        $this->actingAs($usuario)->withSession(['auth_password_hash' => $usuario->password_hash]);
        config(['services.openai.key' => 'clave-solo-prueba']);
        Http::preventStrayRequests();
        $this->travelTo(CarbonImmutable::parse('2026-11-23 12:00:00', 'America/La_Paz'));
        return $usuario;
    }

    private function cita(string $fecha, string $nombre, string $estado = 'CONFIRMADA', array $extra = []): Cita
    {
        $cita = Cita::factory()->create($extra + ['fecha_hora_inicio' => $fecha, 'estado' => $estado]);
        $cita->paciente->update(['nombre' => $nombre]);
        $cita->servicios()->attach(Servicio::factory()->create(['nombre' => 'Consulta general'])->getKey());
        return $cita;
    }

    public function test_reconoce_preguntas_y_numeros_sin_alterar_la_navegacion(): void
    {
        $servicio = app(VoiceAppointmentQueryService::class);
        foreach (['6274', '6 2 74', 'seis dos setenta y cuatro', 'seis dos siete cuatro', 'seis mil doscientos setenta y cuatro'] as $id) {
            $this->assertSame(['tipo' => 'ultima', 'paciente' => 6274], $servicio->reconocer('Dime la última cita del paciente con '.$id));
        }
        $this->assertSame(6274, $servicio->reconocer('¿Cuál fue la última cita de la mascota con el número 6274?')['paciente']);
        foreach (['Dime qué citas tengo hoy', 'Léeme las citas de hoy', '¿Qué citas tengo para hoy?', 'dime que citas tengo', 'dime mis citas', 'qué citas tengo', 'dime las citas que tengo hoy', 'dime que citas tengo para el día de hoy'] as $frase) $this->assertSame(['tipo' => 'hoy'], $servicio->reconocer($frase));
        foreach (['agenda de hoy', 'citas de mañana', 'descárgame reportes', 'busca los reportes'] as $frase) $this->assertNull($servicio->reconocer($frase));
        $this->assertNull($servicio->reconocer('dime la última cita del paciente con seis dos extraño')['paciente']);
        $this->assertSame(['tipo' => 'aclarar'], $servicio->reconocer('dime qué citas tengo la semana próxima'));
    }

    public function test_hoy_usa_bolivia_y_devuelve_paciente_hora_servicios_y_estado_sin_openai(): void
    {
        $this->ingresar();
        config(['app.timezone' => 'UTC']);
        $this->travelTo(CarbonImmutable::parse('2026-11-24 02:30:00', 'UTC'));
        $this->cita('2026-11-22 23:59:59', 'Fuera ayer');
        $this->cita('2026-11-23 00:00:00', 'Luna');
        $cita = $this->cita('2026-11-23 09:30:00', 'Toby', 'CANCELADA');
        $cita->servicios()->attach(Servicio::factory()->create(['nombre' => 'Corte de uñas'])->getKey());
        $this->cita('2026-11-24 00:00:00', 'Fuera mañana');
        $respuesta = $this->postJson(route('asistente.comando'), ['texto' => 'Dime qué citas tengo hoy'])
            ->assertOk()->assertJsonPath('accion', 'responder')->assertJsonMissingPath('url')
            ->assertHeader('Cache-Control', 'no-store, private')->json();
        $this->assertStringContainsString('23/11/2026', $respuesta['texto']);
        $this->assertStringContainsString('hay 2 citas', $respuesta['texto']);
        foreach (['Luna, a las 00:00', 'Toby, a las 09:30', 'Consulta general', 'Corte de uñas', 'cancelada', 'No se confirma su realización'] as $parte) $this->assertStringContainsString($parte, $respuesta['texto']);
        $this->assertStringNotContainsString('Fuera', $respuesta['texto']);
        Http::assertNothingSent();
        $this->assertDatabaseHas('auditoria_logs', ['accion' => 'VOZ_INTERPRETAR']);
    }

    public function test_ultima_cita_exige_id_exacto_y_atencion_terminada_para_describir_realizacion(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create(['id_paciente' => 6274, 'nombre' => 'Luna']);
        $this->cita('2026-11-10 08:00:00', 'Luna', 'COMPLETADA', ['id_paciente' => $paciente->getKey()]);
        $ultima = $this->cita('2026-11-20 11:15:00', 'Luna', 'COMPLETADA', ['id_paciente' => $paciente->getKey()]);
        $atencion = Atencion::factory()->create(['id_cita' => $ultima->getKey(), 'id_paciente' => $paciente->getKey(), 'estado' => 'FINALIZADA']);
        AtencionServicio::factory()->create(['id_atencion' => $atencion->getKey(), 'id_servicio' => Servicio::factory()->create(['nombre' => 'Vacunación aplicada'])->getKey()]);
        $this->cita('2026-11-25 11:00:00', 'Luna', 'PROGRAMADA', ['id_paciente' => $paciente->getKey()]);
        $this->cita('2026-11-22 10:00:00', 'Luna', 'COMPLETADA');
        $r = $this->postJson(route('asistente.comando'), ['texto' => 'Dime la última cita del paciente con seis dos setenta y cuatro'])->assertOk()->json();
        foreach (['Última cita de Luna', 'viernes 20 de noviembre de 2026', '11:15', 'Servicios registrados en atención terminada: Vacunación aplicada'] as $texto) $this->assertStringContainsString($texto, $r['texto']);
        $this->assertStringNotContainsString('Consulta general', $r['texto']);
        $this->assertStringNotContainsString('domingo 22', $r['texto']);
        $ultima->update(['estado' => 'CANCELADA']);
        $r = $this->postJson(route('asistente.comando'), ['texto' => 'Dime la última cita del paciente 6274'])->assertOk()->json();
        $this->assertStringContainsString('cancelada', $r['texto']);
        $this->assertStringNotContainsString('Servicios registrados en atención terminada:', $r['texto']);
        Http::assertNothingSent();
    }

    public function test_programadas_canceladas_inasistencias_y_completadas_sin_evidencia_no_se_declaran_realizadas(): void
    {
        $this->ingresar();
        foreach (['PROGRAMADA', 'CANCELADA', 'INASISTENCIA', 'NO_ASISTIO', 'COMPLETADA'] as $estado) {
            $cita = $this->cita('2026-11-20 09:00:00', 'Paciente de prueba', $estado);
            $atencion = Atencion::factory()->create(['id_cita' => $cita->getKey(), 'id_paciente' => $cita->id_paciente, 'estado' => 'EN_CURSO']);
            AtencionServicio::factory()->create(['id_atencion' => $atencion->getKey(), 'id_servicio' => Servicio::factory()->create(['nombre' => 'Procedimiento aún en curso'])->getKey()]);
            $r = $this->postJson(route('asistente.comando'), ['texto' => 'Dime la última cita del paciente '.$cita->id_paciente])->assertOk()->json();
            $this->assertStringContainsString('Servicios programados: Consulta general', $r['texto']);
            $this->assertStringNotContainsString('Servicios registrados en atención terminada:', $r['texto']);
        }
    }

    public function test_profesionales_reciben_solo_sus_citas_y_recepcion_la_agenda_operativa(): void
    {
        $usuario = $this->ingresar('VETERINARIO');
        Profesional::factory()->create(['id_persona' => $usuario->id_persona]);
        $propia = $this->cita('2026-11-23 10:00:00', 'Asignada', extra: ['id_profesional' => $usuario->id_persona]);
        $ajena = $this->cita('2026-11-23 11:00:00', 'Ajena');
        $r = $this->postJson(route('asistente.comando'), ['texto' => 'Dime qué citas tengo hoy'])->assertOk()->json();
        $this->assertStringContainsString('Asignada', $r['texto']);
        $this->assertStringNotContainsString('Ajena', $r['texto']);
        $r = $this->postJson(route('asistente.comando'), ['texto' => 'Dime la última cita del paciente '.$ajena->id_paciente])->assertOk()->json();
        $this->assertStringContainsString('No hay citas pasadas en tu agenda', $r['texto']);
        $this->assertStringNotContainsString('Ajena', $r['texto']);
        $this->ingresar('RECEPCION');
        $r = $this->postJson(route('asistente.comando'), ['texto' => 'Dime qué citas tengo hoy'])->assertOk()->json();
        $this->assertStringContainsString('Asignada', $r['texto']);
        $this->assertStringContainsString('Ajena', $r['texto']);
    }

    public function test_sin_permiso_no_se_consulta_y_sin_ficha_profesional_no_se_amplia_la_agenda(): void
    {
        $this->ingresar('TRANSPORTE');
        foreach (['Dime qué citas tengo hoy', 'Dime la última cita del paciente 6274'] as $texto) $this->postJson(route('asistente.comando'), compact('texto'))->assertForbidden();
        $this->ingresar('SPA');
        $this->cita('2026-11-23 10:00:00', 'Ajena');
        $r = $this->postJson(route('asistente.comando'), ['texto' => 'Dime qué citas tengo hoy'])->assertOk()->json();
        $this->assertStringContainsString('No hay citas asignadas a ti', $r['texto']);
        $this->assertStringNotContainsString('Ajena', $r['texto']);
    }

    public function test_respuestas_vacias_y_numero_invalido_son_locales(): void
    {
        $this->ingresar();
        foreach (['Dime qué citas tengo hoy' => 'No hay citas', 'Dime la última cita del paciente 6274' => 'No hay citas pasadas', 'Dime la última cita del paciente Luna' => 'identificador exacto'] as $texto => $esperado) {
            $r = $this->postJson(route('asistente.comando'), compact('texto'))->assertOk()->json();
            $this->assertStringContainsString($esperado, $r['texto']);
        }
        Http::assertNothingSent();
    }

    public function test_lectura_por_bloques_no_pierde_citas_con_la_misma_hora(): void
    {
        $this->ingresar();
        for ($i = 1; $i <= 6; $i++) $this->cita('2026-11-23 10:00:00', 'Paciente '.$i);
        $r = $this->postJson(route('asistente.comando'), ['texto' => 'Dime qué citas tengo hoy'])->assertOk()->assertJsonPath('siguiente_pagina_citas', 2)->json();
        $this->assertStringContainsString('Paciente 5', $r['texto']);
        $this->assertStringNotContainsString('Paciente 6', $r['texto']);
        $r = $this->postJson(route('asistente.comando'), ['texto' => 'siguientes citas', 'pagina_citas' => 2])->assertOk()->assertJsonPath('siguiente_pagina_citas', null)->json();
        $this->assertStringContainsString('Paciente 6', $r['texto']);
    }

    public function test_permiso_de_agenda_no_revela_servicios_de_atencion_sin_permiso_de_atenciones(): void
    {
        $usuario = $this->ingresar('AGENDA_LECTURA');
        $rol = $usuario->roles()->first();
        $rol->update(['permisos_configurados' => true]);
        $rol->permisos()->attach(Permiso::create(['nombre' => 'Ver agenda de prueba', 'codigo' => 'VER_CITAS', 'modulo' => 'citas'])->getKey());
        $cita = $this->cita('2026-11-20 10:00:00', 'Luna', 'COMPLETADA');
        $atencion = Atencion::factory()->create(['id_cita' => $cita->getKey(), 'id_paciente' => $cita->id_paciente, 'estado' => 'FINALIZADA']);
        AtencionServicio::factory()->create(['id_atencion' => $atencion->getKey(), 'id_servicio' => Servicio::factory()->create(['nombre' => 'Servicio reservado a atenciones'])->getKey()]);
        $r = $this->postJson(route('asistente.comando'), ['texto' => 'Dime la última cita del paciente '.$cita->id_paciente])->assertOk()->json();
        $this->assertStringContainsString('Servicios programados: Consulta general', $r['texto']);
        $this->assertStringNotContainsString('Servicio reservado a atenciones', $r['texto']);
        Http::assertNothingSent();
    }

    public function test_transcripcion_observada_sin_hoy_responde_y_no_navega(): void
    {
        $this->ingresar();
        $this->cita('2026-11-23 09:30:00', 'Luna');
        foreach (['dime que citas tengo', 'dime qué citas tengo hoy'] as $texto) {
            $r = $this->postJson(route('asistente.comando'), compact('texto'))->assertOk()->assertJsonPath('accion', 'responder')->assertJsonMissingPath('url')->json();
            $this->assertStringContainsString('Luna, a las 09:30', $r['texto']);
        }
        $this->postJson(route('asistente.comando'), ['texto' => 'dime qué citas tengo la semana próxima'])->assertOk()->assertJsonPath('accion', 'aclarar')->assertJsonMissingPath('url');
        $this->postJson(route('asistente.comando'), ['texto' => 'abre citas'])->assertOk()->assertJsonPath('accion', 'navegar');
        Http::assertNothingSent();
    }
}
