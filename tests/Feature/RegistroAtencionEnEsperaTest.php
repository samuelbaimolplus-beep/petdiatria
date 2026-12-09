<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\Cita;
use App\Modulos\ClientesMascotas\Models\Especie;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Raza;
use App\Modulos\InventarioProductos\Models\Producto;
use App\Modulos\ServiciosEspeciales\Models\ServicioDomicilio;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class RegistroAtencionEnEsperaTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        $usuario = Usuario::factory()->create(['estado' => 'ACTIVO']);
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => 'SUPER_ADMIN'], ['estado' => 'ACTIVO']));
        $this->actingAs($usuario)->withSession(['auth_password_hash' => $usuario->password_hash]);
        $this->travelTo(Carbon::parse('2026-11-25 10:00:00'));
    }

    private function datos(string $tipo = 'ESTETICA'): array
    {
        $especie = Especie::firstOrCreate(['nombre' => 'Perro']);
        $raza = Raza::factory()->create(['id_especie' => $especie->getKey()]);
        $paciente = Paciente::factory()->create(['estado' => 'ACTIVO', 'id_raza' => $raza->getKey()]);
        $profesional = Profesional::factory()->create(['estado' => 'ACTIVO']);
        $servicio = Servicio::factory()->create(['estado' => 'ACTIVO', 'categoria' => $tipo, 'precio_base' => 50]);

        return [
            'id_paciente' => $paciente->getKey(), 'id_profesional' => $profesional->getKey(),
            'tipo_atencion' => $tipo, 'fecha_hora_inicio' => now()->toDateTimeString(),
            'motivo_consulta' => 'Consulta programada',
            'servicios' => [['id_servicio' => $servicio->getKey(), 'cantidad' => 1]],
        ];
    }

    private function cita(array $datos): Cita
    {
        return Cita::factory()->create([
            'id_paciente' => $datos['id_paciente'], 'id_profesional' => $datos['id_profesional'],
            'estado' => 'CONFIRMADA', 'fecha_hora_inicio' => now(), 'fecha_hora_fin' => now()->addHour(),
        ]);
    }

    public function test_formulario_selecciona_en_espera_por_defecto(): void
    {
        $this->get(route('atenciones.create'))->assertOk()
            ->assertSee('value="PENDIENTE" selected', false)
            ->assertSee('EN ESPERA (Aún sin iniciar)')
            ->assertDontSee('value="EN_CURSO" selected', false);
    }

    public function test_registro_estetico_queda_en_espera_hasta_inicio_manual(): void
    {
        $datos = $this->datos();
        $this->postJson(route('atenciones.store'), $datos)->assertCreated();
        $atencion = Atencion::sole();
        $this->assertSame('PENDIENTE', $atencion->estado);
        $this->assertNull($atencion->fecha_hora_fin);
        $this->get(route('atenciones.show', $atencion))->assertOk()->assertSee('En espera')->assertSee('Iniciar atención')
            ->assertSee('Aún sin iniciar')->assertDontSee('En curso actualmente')
            ->assertDontSee('action="'.route('atenciones.finalizar', $atencion).'"', false);
        $this->get(route('atenciones.index', ['estado' => 'PENDIENTE']))->assertOk()
            ->assertViewHas('metrics', fn ($metricas) => $metricas['en_curso'] === 0)
            ->assertViewHas('atenciones', fn ($lista) => $lista->total() === 1);

        $this->travel(20)->minutes();
        $this->post(route('atenciones.iniciar', $atencion), ['id_profesional_inicio' => $datos['id_profesional']])
            ->assertSessionHasNoErrors()->assertRedirect();
        $atencion->refresh();
        $this->assertSame('EN_CURSO', $atencion->estado);
        $this->assertSame(now()->toDateTimeString(), $atencion->fecha_hora_inicio);
        $this->assertDatabaseCount('atenciones', 1);
        $this->assertDatabaseCount('participacion_atencions', 1);
    }

    public function test_consulta_con_cita_espera_y_actualiza_la_agenda_al_iniciar_y_finalizar(): void
    {
        $datos = $this->datos('VETERINARIA');
        $cita = $this->cita($datos);
        $this->postJson(route('atenciones.store'), $datos + ['id_cita' => $cita->getKey(), 'estado' => 'PENDIENTE'])->assertCreated();
        $atencion = Atencion::sole();
        $this->assertSame('PENDIENTE', $atencion->estado);
        $this->assertSame('CONFIRMADA', $cita->fresh()->estado);
        $this->assertNotNull($atencion->atencionVeterinaria);

        $this->post(route('atenciones.finalizar', $atencion))->assertSessionHasErrors('estado');
        $this->assertSame('PENDIENTE', $atencion->fresh()->estado);
        $this->assertNull($atencion->fresh()->fecha_hora_fin);
        $this->assertSame('CONFIRMADA', $cita->fresh()->estado);

        $this->post(route('atenciones.iniciar', $atencion), ['id_profesional_inicio' => $datos['id_profesional']])
            ->assertSessionHasNoErrors();
        $this->assertSame('EN_ATENCION', $cita->fresh()->estado);
        $this->post(route('atenciones.finalizar', $atencion))->assertSessionHasNoErrors();
        $this->assertSame('ATENDIDA', $cita->fresh()->estado);
        $this->assertSame('FINALIZADA', $atencion->fresh()->estado);
    }

    public function test_visita_a_domicilio_no_se_inicia_al_registrar_el_ingreso(): void
    {
        $datos = $this->datos();
        $cita = $this->cita($datos);
        $domicilio = ServicioDomicilio::create(['id_cita' => $cita->getKey(), 'estado' => 'EN_DOMICILIO', 'direccion' => 'Domicilio de prueba']);
        $this->postJson(route('atenciones.store'), $datos + ['id_cita' => $cita->getKey()])->assertCreated();
        $atencion = Atencion::sole();
        $this->assertSame('PENDIENTE', $atencion->estado);
        $this->assertSame('CONFIRMADA', $cita->fresh()->estado);
        $this->assertSame('EN_DOMICILIO', $domicilio->fresh()->estado);

        $this->post(route('atenciones.iniciar', $atencion), ['id_profesional_inicio' => $datos['id_profesional']])
            ->assertSessionHasNoErrors();
        $this->assertSame('EN_CURSO', $atencion->fresh()->estado);
        $this->assertSame('EN_ATENCION', $cita->fresh()->estado);
        $this->assertSame('EN_ATENCION', $domicilio->fresh()->estado);
    }

    public function test_permite_seleccionar_expresamente_en_curso_o_finalizada(): void
    {
        foreach (['EN_CURSO', 'FINALIZADA'] as $estado) {
            $datos = $this->datos();
            $cita = $this->cita($datos);
            $respuesta = $this->postJson(route('atenciones.store'), $datos + ['id_cita' => $cita->getKey(), 'estado' => $estado])->assertCreated();
            $atencion = Atencion::findOrFail($respuesta->json('id'));
            $this->assertSame($estado, $atencion->estado);
            $this->assertSame($estado === 'EN_CURSO' ? 'EN_ATENCION' : 'ATENDIDA', $cita->fresh()->estado);
            $this->assertSame($estado === 'FINALIZADA', $atencion->fecha_hora_fin !== null);
        }
    }

    public function test_registrar_productos_no_inicia_silenciosamente_una_atencion_en_espera(): void
    {
        $producto = Producto::factory()->create();
        $this->postJson(route('atenciones.store'), $this->datos() + [
            'producto_usado' => $producto->getKey(), 'cantidad_usada' => 1,
        ])->assertUnprocessable()->assertJsonValidationErrors('producto_usado');
        $this->assertDatabaseCount('atenciones', 0);
        $this->assertDatabaseCount('uso_producto_atencions', 0);
    }

    public function test_no_inicia_una_atencion_cuya_cita_fue_cancelada_mientras_esperaba(): void
    {
        $datos = $this->datos();
        $cita = $this->cita($datos);
        $this->postJson(route('atenciones.store'), $datos + ['id_cita' => $cita->getKey()])->assertCreated();
        $atencion = Atencion::sole();
        $cita->update(['estado' => 'CANCELADA']);
        $this->post(route('atenciones.iniciar', $atencion), ['id_profesional_inicio' => $datos['id_profesional']])
            ->assertSessionHasErrors('iniciar_atencion');
        $this->assertSame('PENDIENTE', $atencion->fresh()->estado);
        $this->assertSame($datos['fecha_hora_inicio'], $atencion->fresh()->fecha_hora_inicio);
        $this->assertSame('CANCELADA', $cita->fresh()->estado);
        $this->assertDatabaseCount('participacion_atencions', 1);
    }
}
