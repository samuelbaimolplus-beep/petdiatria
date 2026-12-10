<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\CajaPagos\Models\MetodoPago;
use App\Modulos\CajaPagos\Models\SesionCaja;
use App\Modulos\ClientesMascotas\Models\Especie;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Raza;
use App\Modulos\ServiciosEspeciales\Models\Paquete;
use App\Modulos\ServiciosEspeciales\Models\Suscripcion;
use App\Modulos\ServiciosEspeciales\Services\ProponerSuscripcion;
use App\Modulos\ServiciosProfesionales\Models\HorarioProfesional;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use Carbon\Carbon;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Tests\TestCase;

class PaquetesSuscripcionTest extends TestCase
{
    use RefreshDatabase;

    protected function setUp(): void
    {
        parent::setUp();
        if (! ProponerSuscripcion::disponible()) {
            $this->markTestSkipped('Requiere el esquema IMP01 en la base de pruebas.');
        }
    }

    private function ingresar(string $nombreRol): void
    {
        $rol = Rol::firstOrCreate(['nombre' => $nombreRol], ['estado' => 'ACTIVO']);
        $usuario = Usuario::factory()->create();
        $usuario->roles()->attach($rol);
        $this->actingAs($usuario)->withSession(['auth_password_hash' => $usuario->password_hash]);
    }

    public function test_avisa_que_falta_un_plan_y_conserva_el_filtro_de_suscripciones_anteriores(): void
    {
        $this->ingresar('SUPER_ADMIN');
        $banio = Servicio::factory()->create(['estado' => 'INACTIVO']);
        $banio->forceFill(['es_banio' => true])->save();
        $plan = Paquete::factory()->create(['nombre' => 'Plan anterior', 'tipo_paquete' => 'BANIOS_QUINCENAL', 'frecuencia_dias' => 14]);
        $plan->detallePaquetes()->create(['id_servicio' => $banio->getKey(), 'cantidad_incluida' => 2]);
        Suscripcion::factory()->create(['id_paquete' => $plan->getKey(), 'estado' => 'CANCELADA']);
        Paquete::factory()->create(['nombre' => 'Combo general']);

        $this->get(route('paquetes.suscripciones', ['id_paquete' => $plan->getKey()]))->assertOk()
            ->assertSee('No hay planes de suscripción disponibles.')
            ->assertSee('Configurar plan de suscripción')
            ->assertDontSee('Registrar propuesta')
            ->assertViewHas('paquetesDisponibles', fn ($paquetes) => $paquetes->isEmpty())
            ->assertViewHas('paquetesFiltro', fn ($paquetes) => $paquetes->modelKeys() === [$plan->getKey()]);
        $this->assertNull(ProponerSuscripcion::ofertaDisponible($plan));

        $this->ingresar('RECEPCION');
        $this->get(route('paquetes.suscripciones'))->assertOk()
            ->assertSee('Solicita a administración que habilite un plan.')
            ->assertDontSee('Configurar plan de suscripción');
    }

    public function test_crea_plan_desde_suscripciones_y_permite_cotizar_agendar_y_guardar_una_propuesta(): void
    {
        $this->travelTo(Carbon::parse('2030-01-07 08:00', 'America/La_Paz'));
        $this->ingresar('SUPER_ADMIN');
        $banio = Servicio::factory()->create(['nombre' => 'Baño con cepillado', 'categoria' => 'ESTETICA', 'precio_base' => '65.00']);
        $banio->forceFill(['es_banio' => true])->save();
        $this->get(route('paquetes.create', ['suscripcion' => 1]))->assertOk()
            ->assertSee('Configurar plan de suscripción')
            ->assertSee('Selecciona una modalidad de baños');
        $datos = [
            'desde_suscripciones' => '1', 'nombre' => 'Cuidado mensual', 'estado' => 'ACTIVO',
            'descuento_porcentaje' => '11.54', 'servicios' => [['id_servicio' => $banio->getKey(), 'cantidad_incluida' => 1]],
        ];
        $this->post(route('paquetes.store'), $datos)->assertSessionHasErrors('tipo_paquete');
        $guardado = $this->post(route('paquetes.store'), $datos + ['tipo_paquete' => 'BANIOS_QUINCENAL']);
        $plan = Paquete::where('nombre', 'Cuidado mensual')->sole();
        $url = route('paquetes.suscripciones', ['nuevo_paquete' => $plan->getKey()]);
        $guardado->assertSessionHasNoErrors()->assertRedirect($url);
        $this->get($url)->assertOk()
            ->assertSee('Cuidado mensual · 2 sesiones')
            ->assertViewHas('nuevoPaquete', fn (Paquete $paquete) => $paquete->is($plan));
        $this->assertSame('115.00', (string) $plan->precio);
        $this->assertSame(2, (int) $plan->detallePaquetes()->sole()->cantidad_incluida);

        $especie = Especie::firstOrCreate(['nombre' => 'Perro']);
        $raza = Raza::factory()->create(['id_especie' => $especie->getKey()]);
        $paciente = Paciente::factory()->create(['id_raza' => $raza->getKey()]);
        $profesional = Profesional::factory()->create(['estado' => 'ACTIVO']);
        $profesional->servicios()->attach($banio, ['estado' => 'ACTIVO']);
        HorarioProfesional::factory()->create([
            'id_profesional' => $profesional->getKey(), 'dia_semana' => 1, 'hora_inicio' => '09:00:00', 'hora_fin' => '16:00:00',
        ]);
        TiempoEstimado::factory()->create([
            'id_servicio' => $banio->getKey(), 'id_especie' => $especie->getKey(),
            'peso_min' => null, 'peso_max' => null, 'duracion_minutos' => 30,
        ]);
        $propuesta = [
            'id_propietario' => $paciente->id_propietario, 'id_paciente' => $paciente->getKey(),
            'id_paquete' => $plan->getKey(), 'inicio' => '2030-01-14T10:00', 'precio_manual' => '0',
        ];
        $this->ingresar('RECEPCION');
        $this->postJson(route('paquetes.suscripciones.agenda'), $propuesta)->assertOk()
            ->assertJsonCount(2, 'turnos')->assertJsonPath('turnos.0.mensaje', null)->assertJsonPath('turnos.1.mensaje', null);
        $this->post(route('paquetes.suscripciones.store'), $propuesta)->assertSessionHasNoErrors();
        $suscripcion = Suscripcion::where('id_paquete', $plan->getKey())->sole();
        $this->assertSame('PENDIENTE_PAGO', $suscripcion->estado);
        $this->assertSame('115.00', (string) $suscripcion->precio_final);
        $this->assertDatabaseCount('sesiones_suscripcion', 2);
        $this->assertDatabaseCount('pagos', 0);

        $this->get(route('paquetes.suscripciones.show', $suscripcion))->assertOk()->assertSee('Generar contrato para firma');
        $contrato = $this->post(route('paquetes.suscripciones.contrato', $suscripcion))->assertOk();
        $this->assertStringStartsWith('%PDF', $contrato->getContent());
        $this->post(route('caja.sesion.abrir'), ['monto_inicial' => '0.00'])->assertSessionHasNoErrors();
        $efectivo = MetodoPago::firstOrCreate(['nombre' => 'EFECTIVO'], ['estado' => 'ACTIVO']);
        $confirmacion = ['firma' => '1', 'id_persona_pagador' => $paciente->id_propietario,
            'medios' => [['id_metodo_pago' => $efectivo->getKey(), 'monto' => '115.00']]];
        $urlConfirmar = route('paquetes.suscripciones.confirmar', $suscripcion);
        $this->post($urlConfirmar, $confirmacion)->assertRedirect()->assertSessionHasNoErrors();
        $this->post($urlConfirmar, $confirmacion)->assertRedirect()->assertSessionHasNoErrors();
        $suscripcion->refresh();
        $this->assertSame('PROGRAMADA', $suscripcion->estado);
        $this->assertDatabaseHas('pagos', ['id_pago' => $suscripcion->id_pago, 'id_sesion_caja' => SesionCaja::sole()->getKey()]);
        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseCount('citas', 2);
    }
}
