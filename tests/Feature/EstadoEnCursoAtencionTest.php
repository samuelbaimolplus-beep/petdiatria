<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Http\Resources\AtencionResource;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\GestionClinica\Models\AtencionVeterinaria;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class EstadoEnCursoAtencionTest extends TestCase
{
    use RefreshDatabase;

    private function ingresar(): void
    {
        $u = Usuario::factory()->create();
        $r = Rol::factory()->create(['nombre' => 'SUPER_ADMIN', 'estado' => 'ACTIVO']);
        $u->roles()->attach($r->id_rol);
        $this->withSession(['auth_password_hash' => $u->password_hash])->actingAs($u);
    }

    private function historica(): Atencion
    {
        $a = Atencion::factory()->create(['id_cita' => null, 'estado' => 'EN_CURSO', 'fecha_hora_fin' => null]);
        DB::table('atenciones')->where('id_atencion', $a->id_atencion)->update(['estado' => 'EN_PROCESO']);

        return $a->fresh();
    }

    public function test_lectura_y_respuesta_json_presentan_el_alias_como_en_curso(): void
    {
        $a = $this->historica();
        $this->assertSame('EN_CURSO', $a->estado);
        $this->assertSame('EN_PROCESO', $a->getRawOriginal('estado'));
        $this->assertSame('EN_CURSO', (new AtencionResource($a))->resolve()['estado']);
        $a->estado = 'EN_PROCESO';
        $a->save();
        $this->assertDatabaseHas('atenciones', ['id_atencion' => $a->id_atencion, 'estado' => 'EN_CURSO']);
    }

    public function test_migracion_solo_unifica_el_nombre_sin_alterar_otros_datos(): void
    {
        $a = $this->historica();
        foreach (['PENDIENTE', 'EN_CURSO', 'FINALIZADA', 'COMPLETADA', 'CANCELADA'] as $estado) {
            Atencion::factory()->create(['estado' => $estado]);
        }
        $antes = DB::table('atenciones')->orderBy('id_atencion')->get()->map(fn ($fila) => (array) $fila)->all();
        $migracion = require database_path('migrations/2026_11_02_170000_unificar_estado_en_curso_atenciones.php');
        $migracion->up();
        $migracion->up();
        $despues = DB::table('atenciones')->orderBy('id_atencion')->get()->map(fn ($fila) => (array) $fila)->all();
        $esperado = array_map(function ($fila) {
            if ($fila['estado'] === 'EN_PROCESO') {
                $fila['estado'] = 'EN_CURSO';
            }

            return $fila;
        }, $antes);
        $this->assertSame($esperado, $despues);
        $this->assertSame(2, Atencion::enCurso()->count());
        $migracion->down();
        $this->assertDatabaseHas('atenciones', ['id_atencion' => $a->id_atencion, 'estado' => 'EN_CURSO']);
    }

    public function test_filtro_y_contador_incluyen_historicos_y_canonicos_sin_duplicarlos(): void
    {
        $this->ingresar();
        $this->historica();
        Atencion::factory()->create(['estado' => 'EN_CURSO']);
        Atencion::factory()->create(['estado' => 'PENDIENTE']);
        foreach (['EN_CURSO', 'EN_PROCESO'] as $filtro) {
            $this->get('/atenciones?estado='.$filtro)->assertOk()
                ->assertViewHas('metrics', fn ($m) => $m['en_curso'] === 2)
                ->assertViewHas('filters', fn ($f) => $f['estado'] === 'EN_CURSO')
                ->assertViewHas('atenciones', fn ($lista) => $lista->total() === 2 && $lista->every(fn ($a) => $a->estado === 'EN_CURSO'))
                ->assertDontSee('En proceso');
        }
    }

    public function test_historica_permite_asignar_participante_y_finalizar(): void
    {
        $this->ingresar();
        $a = $this->historica();
        AtencionVeterinaria::create(['id_atencion' => $a->id_atencion, 'motivo_consulta' => 'Unificación de estado']);
        $p = Profesional::factory()->create();
        $this->get('/atenciones/'.$a->id_atencion)->assertOk()->assertSee('@click="partModal = true"', false)->assertSee('En curso');
        $this->post('/atenciones/'.$a->id_atencion.'/participantes', ['id_profesional' => $p->id_persona, 'rol_atencion' => 'ASISTENTE'])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('participacion_atencions', ['id_atencion' => $a->id_atencion, 'id_profesional' => $p->id_persona]);
        $this->post('/atenciones/'.$a->id_atencion.'/finalizar')->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('atenciones', ['id_atencion' => $a->id_atencion, 'estado' => 'FINALIZADA']);
    }

    public function test_panel_no_omite_atenciones_en_curso_actuales_ni_historicas(): void
    {
        $this->ingresar();
        $this->historica();
        Atencion::factory()->create(['estado' => 'EN_CURSO']);
        Atencion::factory()->create(['estado' => 'PENDIENTE']);
        Atencion::factory()->create(['estado' => 'FINALIZADA', 'fecha_hora_fin' => now()]);
        Atencion::factory()->create(['estado' => 'COMPLETADA', 'fecha_hora_fin' => today()->subDay()]);
        $this->get('/dashboard')->assertOk()
            ->assertViewHas('indicadores', fn ($indicadores) => collect($indicadores)->mapWithKeys(fn ($fila) => [$fila[0] => $fila[1]])->only([
                'Pacientes en espera', 'Atenciones en curso', 'Atenciones finalizadas hoy',
            ])->all() === ['Pacientes en espera' => 1, 'Atenciones en curso' => 2, 'Atenciones finalizadas hoy' => 1]);
    }

    public function test_cirugia_nueva_no_vuelve_a_guardar_en_proceso(): void
    {
        $this->ingresar();
        $a = Atencion::factory()->create();
        $p = Profesional::factory()->create();
        $this->post('/cirugias', ['id_paciente' => $a->id_paciente, 'tipo_cirugia' => 'Prueba de estado', 'fecha_programada' => now()->addDay()->format('Y-m-d H:i:s'), 'riesgo_asa' => 'ASA I', 'id_cirujano' => $p->id_persona])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('atenciones', ['observaciones' => 'Intervención quirúrgica programada: Prueba de estado', 'estado' => 'EN_CURSO']);
        $this->assertDatabaseMissing('atenciones', ['estado' => 'EN_PROCESO']);
    }
}
