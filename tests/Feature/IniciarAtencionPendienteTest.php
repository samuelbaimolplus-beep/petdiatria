<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\AuditoriaLog;
use App\Modulos\AdministracionSeguridad\Models\Permiso;
use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\GestionClinica\Models\AtencionVeterinaria;
use App\Modulos\ServiciosEspeciales\Models\AtencionEstetica;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class IniciarAtencionPendienteTest extends TestCase
{
    use RefreshDatabase;

    private function ingresar(string $rol = 'VETERINARIO', bool $soloConsulta = false): Usuario
    {
        $u = Usuario::factory()->create();
        $r = Rol::firstOrCreate(['nombre' => $rol], ['estado' => 'ACTIVO']);
        if ($soloConsulta) {
            $r->update(['permisos_configurados' => true]);
            $p = Permiso::firstOrCreate(['nombre' => 'VER_ATENCIONES'], ['codigo' => 'VER_ATENCIONES', 'modulo' => 'atenciones']);
            $r->permisos()->attach($p->id_permiso);
        }
        $u->roles()->attach($r->id_rol);
        $this->withSession(['auth_password_hash' => $u->password_hash])->actingAs($u);

        return $u;
    }

    private function pendiente(bool $estetica = false): Atencion
    {
        $a = Atencion::factory()->create(['id_cita' => null, 'estado' => 'PENDIENTE', 'fecha_hora_inicio' => '2026-01-21 14:00:00', 'fecha_hora_fin' => null, 'total_final' => '130.00']);
        if ($estetica) {
            AtencionEstetica::create(['id_atencion' => $a->id_atencion, 'modalidad' => 'BAÑO']);
        } else {
            AtencionVeterinaria::create(['id_atencion' => $a->id_atencion, 'motivo_consulta' => 'Consulta de prueba']);
        }

        return $a;
    }

    public function test_veterinario_inicia_pendiente_sin_duplicar_atencion_ni_participacion(): void
    {
        $this->ingresar();
        $a = $this->pendiente();
        $p = Profesional::factory()->create();
        $this->get('/atenciones/'.$a->id_atencion)->assertOk()->assertSee('Iniciar atención')->assertSee($p->persona->nombre);
        $this->post('/atenciones/'.$a->id_atencion.'/iniciar', ['id_profesional_inicio' => $p->id_persona])->assertSessionHasNoErrors()->assertRedirect(route('atenciones.show', $a->id_atencion));
        $iniciada = $a->fresh();
        $this->assertSame('EN_CURSO', $iniciada->estado);
        $this->assertEquals(130, $iniciada->total_final);
        $this->assertNull($iniciada->fecha_hora_fin);
        $this->assertNotSame('2026-01-21 14:00:00', $iniciada->fecha_hora_inicio);
        $this->post('/atenciones/'.$a->id_atencion.'/iniciar', ['id_profesional_inicio' => $p->id_persona])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertSame($iniciada->fecha_hora_inicio, $a->fresh()->fecha_hora_inicio);
        $this->assertDatabaseCount('atenciones', 1);
        $this->assertDatabaseCount('participacion_atencions', 1);
        $log = AuditoriaLog::where('accion', 'INICIAR_ATENCION')->sole();
        $this->assertSame('2026-01-21 14:00:00', $log->detalles['antes']['fecha_hora_inicio']);
        $this->get('/atenciones/'.$a->id_atencion)->assertOk()->assertDontSee('Iniciar atención pendiente')->assertSee('En curso');
    }

    public function test_estetica_inicia_su_atencion_pero_no_una_clinica(): void
    {
        $this->ingresar('ESTETICO');
        $a = $this->pendiente(true);
        $clinica = $this->pendiente();
        $p = Profesional::factory()->create();
        $this->post('/atenciones/'.$a->id_atencion.'/iniciar', ['id_profesional_inicio' => $p->id_persona])->assertSessionHasNoErrors();
        $this->assertSame('EN_CURSO', $a->fresh()->estado);
        $this->get('/atenciones/'.$clinica->id_atencion)->assertOk()->assertDontSee('name="id_profesional_inicio"', false);
        $this->post('/atenciones/'.$clinica->id_atencion.'/iniciar', ['id_profesional_inicio' => $p->id_persona])->assertForbidden();
        $this->assertSame('PENDIENTE', $clinica->fresh()->estado);
    }

    public function test_recepcion_administracion_y_solo_consulta_no_pueden_iniciar(): void
    {
        $a = $this->pendiente(true);
        $p = Profesional::factory()->create();
        foreach (['RECEPCION', 'ADMIN'] as $rol) {
            $this->ingresar($rol);
            $this->get('/atenciones/'.$a->id_atencion)->assertOk()->assertDontSee('name="id_profesional_inicio"', false);
            $this->post('/atenciones/'.$a->id_atencion.'/iniciar', ['id_profesional_inicio' => $p->id_persona])->assertForbidden();
        }
        $this->ingresar('ESTETICO', true);
        $this->post('/atenciones/'.$a->id_atencion.'/iniciar', ['id_profesional_inicio' => $p->id_persona])->assertForbidden();
        $this->assertSame('PENDIENTE', $a->fresh()->estado);
    }

    public function test_rechaza_responsable_ausente_inexistente_o_inactivo_sin_cambios(): void
    {
        $this->ingresar('SUPER_ADMIN');
        $a = $this->pendiente();
        $p = Profesional::factory()->create(['estado' => 'INACTIVO']);
        foreach ([[], ['id_profesional_inicio' => 99999], ['id_profesional_inicio' => $p->id_persona]] as $datos) {
            $this->post('/atenciones/'.$a->id_atencion.'/iniciar', $datos)->assertSessionHasErrors('id_profesional_inicio');
        }
        $this->assertSame('PENDIENTE', $a->fresh()->estado);
        $this->assertDatabaseCount('participacion_atencions', 0);
        $this->assertSame(0, AuditoriaLog::where('accion', 'INICIAR_ATENCION')->count());
    }

    public function test_no_reabre_terminadas_ni_canceladas_ni_pendientes_con_cierre(): void
    {
        $this->ingresar();
        $a = $this->pendiente();
        $p = Profesional::factory()->create();
        foreach (['FINALIZADA', 'COMPLETADA', 'CANCELADA'] as $estado) {
            $a->update(['estado' => $estado]);
            $this->post('/atenciones/'.$a->id_atencion.'/iniciar', ['id_profesional_inicio' => $p->id_persona])->assertSessionHasErrors('iniciar_atencion');
            $this->assertSame($estado, $a->fresh()->estado);
        }
        $a->update(['estado' => 'PENDIENTE', 'fecha_hora_fin' => now()]);
        $this->post('/atenciones/'.$a->id_atencion.'/iniciar', ['id_profesional_inicio' => $p->id_persona])->assertSessionHasErrors('iniciar_atencion');
    }

    public function test_reutiliza_responsable_existente_y_no_lo_sustituye_silenciosamente(): void
    {
        $this->ingresar();
        $a = $this->pendiente();
        $p = Profesional::factory()->create();
        $otro = Profesional::factory()->create();
        $a->participaciones()->create(['id_profesional' => $p->id_persona, 'rol_atencion' => 'PRINCIPAL']);
        $this->post('/atenciones/'.$a->id_atencion.'/iniciar', ['id_profesional_inicio' => $otro->id_persona])->assertSessionHasErrors('id_profesional_inicio');
        $this->post('/atenciones/'.$a->id_atencion.'/iniciar', ['id_profesional_inicio' => $p->id_persona])->assertSessionHasNoErrors();
        $this->assertDatabaseCount('participacion_atencions', 1);
        $this->assertSame('EN_CURSO', $a->fresh()->estado);
        $this->get('/atenciones?estado=PENDIENTE')->assertOk()->assertViewHas('atenciones', fn ($lista) => $lista->total() === 0);
    }
}
