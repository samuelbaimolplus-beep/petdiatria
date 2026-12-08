<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Raza;
use App\Modulos\AgendaAtencion\Services\DuracionCita;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use App\Modulos\ServiciosProfesionales\Services\HabilitarServiciosEstetica;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Validation\ValidationException;
use Tests\TestCase;

class ProfesionalesCompatiblesTest extends TestCase
{
    use RefreshDatabase;

    private function ingresar(string $rol = 'RECEPCION'): void
    {
        $usuario = Usuario::factory()->create(['estado' => 'ACTIVO']);
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => $rol]));
        $this->actingAs($usuario)->withSession(['auth_password_hash' => $usuario->password_hash]);
    }

    private function habilitar(Paciente $paciente, string $categoria = 'ESTETICA', bool $domicilio = true): array
    {
        $servicio = Servicio::factory()->create(['categoria' => $categoria, 'estado' => 'ACTIVO', 'disponible_domicilio' => $domicilio]);
        TiempoEstimado::factory()->create(['id_servicio' => $servicio->getKey(), 'id_especie' => $paciente->raza->id_especie, 'peso_min' => null, 'peso_max' => null, 'duracion_minutos' => 30]);
        $profesional = Profesional::factory()->create(['estado' => 'ACTIVO', 'especialidad' => $categoria === 'ESTETICA' ? 'Estética general' : 'Veterinaria general']);
        $profesional->servicios()->attach($servicio);

        return [$servicio, $profesional];
    }

    public function test_filtra_por_especie_y_area_y_cambia_al_seleccionar_otra_mascota(): void
    {
        $this->ingresar();
        $perro = Paciente::factory()->create();
        $gato = Paciente::factory()->create();
        $perro->raza->especie->update(['nombre' => 'Perro']);
        $gato->raza->especie->update(['nombre' => 'Gato']);
        [, $esteticaPerro] = $this->habilitar($perro);
        [, $esteticaGato] = $this->habilitar($gato);
        [, $veterinario] = $this->habilitar($perro, 'VETERINARIA');
        foreach ([[$perro, 'ESTETICA'], [$gato, 'ESTETICA']] as [$paciente, $tipo]) {
            $this->getJson(route('profesionales.compatibles', ['contexto' => 'atenciones', 'id_paciente' => $paciente->getKey(), 'tipo' => $tipo]))
                ->assertOk()->assertJsonCount(2, 'profesionales')->assertJsonPath('profesionales.0.id', $esteticaPerro->getKey())
                ->assertJsonPath('profesionales.1.id', $esteticaGato->getKey());
        }
        $this->getJson(route('profesionales.compatibles', ['contexto' => 'atenciones', 'id_paciente' => $perro->getKey(), 'tipo' => 'VETERINARIA']))
            ->assertOk()->assertJsonCount(1, 'profesionales')->assertJsonPath('profesionales.0.id', $veterinario->getKey());
    }

    public function test_exige_todos_los_servicios_y_omite_profesionales_y_asignaciones_inactivos(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create();
        $paciente->raza->especie->update(['nombre' => 'Perro']);
        [$primero, $profesional] = $this->habilitar($paciente);
        [$segundo, $otro] = $this->habilitar($paciente);
        $profesional->servicios()->attach($segundo);
        $datos = ['contexto' => 'citas', 'id_paciente' => $paciente->getKey(), 'servicios' => [$primero->getKey(), $segundo->getKey()]];
        $this->getJson(route('profesionales.compatibles', $datos))->assertOk()->assertJsonCount(1, 'profesionales')->assertJsonPath('profesionales.0.id', $profesional->getKey());
        $profesional->servicios()->updateExistingPivot($segundo->getKey(), ['estado' => 'INACTIVO']);
        $this->getJson(route('profesionales.compatibles', $datos))->assertOk()->assertJsonCount(0, 'profesionales');
        $otro->update(['estado' => 'INACTIVO']);
        $datos['servicios'] = [$segundo->getKey()];
        $this->getJson(route('profesionales.compatibles', $datos))->assertOk()->assertJsonCount(0, 'profesionales');
    }

    public function test_domicilio_solo_incluye_estetica_ofrecida_a_domicilio_y_no_confunde_tiempos_con_habilitacion(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create();
        $paciente->raza->especie->update(['nombre' => 'Gato']);
        [, $domicilio] = $this->habilitar($paciente);
        $this->habilitar($paciente, 'ESTETICA', false);
        $this->habilitar($paciente, 'VETERINARIA');
        $this->getJson(route('profesionales.compatibles', ['contexto' => 'servicio_domicilio', 'id_paciente' => $paciente->getKey()]))
            ->assertOk()->assertJsonCount(1, 'profesionales')->assertJsonPath('profesionales.0.id', $domicilio->getKey());
        TiempoEstimado::query()->delete();
        $this->getJson(route('profesionales.compatibles', ['contexto' => 'servicio_domicilio', 'id_paciente' => $paciente->getKey()]))
            ->assertOk()->assertJsonCount(1, 'profesionales')->assertJsonPath('profesionales.0.id', $domicilio->getKey());
    }

    public function test_no_expone_personal_sin_permiso_del_contexto(): void
    {
        $this->ingresar('TRANSPORTE');
        $this->getJson(route('profesionales.compatibles', ['contexto' => 'atenciones', 'id_paciente' => Paciente::factory()->create()->getKey()]))->assertForbidden();
    }

    public function test_estetica_admite_cualquier_raza_de_perro_o_gato(): void
    {
        $this->ingresar();
        foreach (['Perro', 'Gato'] as $nombre) {
            $paciente = Paciente::factory()->create();
            $paciente->raza->especie->update(['nombre' => $nombre]);
            [$servicio, $profesional] = $this->habilitar($paciente);
            $otraRaza = Raza::factory()->create(['id_especie' => $paciente->raza->id_especie]);
            $otraMascota = Paciente::factory()->create(['id_raza' => $otraRaza->getKey()]);
            foreach ([$paciente, $otraMascota] as $mascota) {
                $this->getJson(route('profesionales.compatibles', ['contexto' => 'citas', 'id_paciente' => $mascota->getKey(), 'servicios' => [$servicio->getKey()]]))
                    ->assertOk()->assertJsonCount(1, 'profesionales')->assertJsonPath('profesionales.0.id', $profesional->getKey());
                $this->assertSame([$servicio->getKey() => 30], app(DuracionCita::class)->calcular($mascota->getKey(), [$servicio->getKey()]));
            }
        }
    }

    public function test_estetica_excluye_otras_especies_aunque_tengan_asignaciones_y_tiempos(): void
    {
        $this->ingresar();
        foreach (['Conejo', 'Ave', 'Especie desconocida'] as $nombre) {
            $paciente = Paciente::factory()->create();
            $paciente->raza->especie->update(['nombre' => $nombre]);
            [$servicio] = $this->habilitar($paciente);
            foreach (['citas', 'atenciones', 'servicio_domicilio'] as $contexto) {
                $this->getJson(route('profesionales.compatibles', ['contexto' => $contexto, 'id_paciente' => $paciente->getKey(), 'servicios' => [$servicio->getKey()]]))
                    ->assertOk()->assertJsonCount(0, 'profesionales')->assertJsonPath('mensaje', 'Los servicios de estética solo están disponibles para perros y gatos, de cualquier raza.');
            }
            try {
                app(DuracionCita::class)->calcular($paciente->getKey(), [$servicio->getKey()]);
                $this->fail('No se debe permitir agendar estética para esta especie.');
            } catch (ValidationException $e) {
                $this->assertArrayHasKey('id_paciente', $e->errors());
            }
            [$consulta, $veterinario] = $this->habilitar($paciente, 'VETERINARIA');
            $this->getJson(route('profesionales.compatibles', ['contexto' => 'citas', 'id_paciente' => $paciente->getKey(), 'servicios' => [$consulta->getKey()]]))
                ->assertOk()->assertJsonPath('profesionales.0.id', $veterinario->getKey());
        }
    }

    public function test_todos_los_esteticos_atienden_perros_aunque_su_especialidad_diga_felina(): void
    {
        $this->ingresar();
        $perro = Paciente::factory()->create();
        $perro->raza->especie->update(['nombre' => 'Perro']);
        [$servicio, $canino] = $this->habilitar($perro);
        $canino->update(['especialidad' => 'Estética canina']);
        $felino = Profesional::factory()->create(['estado' => 'ACTIVO', 'especialidad' => 'Estética felina']);
        $felino->servicios()->attach($servicio);
        $ambos = Profesional::factory()->create(['estado' => 'ACTIVO', 'especialidad' => 'Estética canina y felina']);
        $ambos->servicios()->attach($servicio);
        $this->getJson(route('profesionales.compatibles', ['contexto' => 'servicio_domicilio', 'id_paciente' => $perro->getKey(), 'servicios' => [$servicio->getKey()]]))
            ->assertOk()->assertJsonCount(3, 'profesionales')
            ->assertJsonPath('profesionales.0.id', $canino->getKey())->assertJsonPath('profesionales.1.id', $felino->getKey())
            ->assertJsonPath('profesionales.2.id', $ambos->getKey());
    }

    public function test_todos_los_esteticos_ofrecen_bano_y_corte_y_la_cita_elige_la_combinacion(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create();
        $paciente->raza->especie->update(['nombre' => 'Perro']);
        [$bano, $primero] = $this->habilitar($paciente);
        [$corte, $segundo] = $this->habilitar($paciente);
        [$consulta, $veterinario] = $this->habilitar($paciente, 'VETERINARIA');
        $segundo->update(['especialidad' => 'Estética felina']);
        app(HabilitarServiciosEstetica::class)->actualizarTodos();

        foreach ([[$bano->getKey()], [$corte->getKey()], [$bano->getKey(), $corte->getKey()]] as $servicios) {
            $this->getJson(route('profesionales.compatibles', ['contexto' => 'citas', 'id_paciente' => $paciente->getKey(), 'servicios' => $servicios]))
                ->assertOk()->assertJsonCount(2, 'profesionales')
                ->assertJsonPath('profesionales.0.id', $primero->getKey())->assertJsonPath('profesionales.1.id', $segundo->getKey());
        }
        $this->assertSame([$consulta->getKey()], $veterinario->servicios()->pluck('servicios.id_servicio')->all());
        $this->assertFalse($primero->servicios()->whereKey($consulta->getKey())->exists());
        app(HabilitarServiciosEstetica::class)->sincronizar($primero, []);
        $this->assertSame(0, $primero->servicios()->count());
        app(HabilitarServiciosEstetica::class)->actualizarTodos();
        $this->assertSame(2, $primero->servicios()->count());
    }

    public function test_nuevo_estetico_recibe_todo_el_catalogo_y_nuevo_servicio_se_habilita_para_todos(): void
    {
        $this->ingresar('SUPER_ADMIN');
        $paciente = Paciente::factory()->create();
        $paciente->raza->especie->update(['nombre' => 'Gato']);
        [$servicio, $existente] = $this->habilitar($paciente);
        $nuevo = Profesional::factory()->create(['estado' => 'ACTIVO', 'especialidad' => 'Groomer']);
        app(HabilitarServiciosEstetica::class)->sincronizar($nuevo);
        $this->assertTrue($nuevo->servicios()->whereKey($servicio->getKey())->exists());
        $this->put(route('profesionales.update-servicios', $existente->getKey()), ['servicios' => []])->assertSessionHasNoErrors();
        $this->assertSame(0, $existente->servicios()->count());
        $this->post('/servicios', [
            'nombre' => 'Cepillado', 'categoria' => 'ESTETICA', 'precio_base' => '50.00',
            'duracion_minutos_defecto' => 30, 'id_especie_defecto' => $paciente->raza->id_especie,
        ])->assertSessionHasNoErrors();
        $cepillado = Servicio::where('nombre', 'Cepillado')->sole();
        foreach ([$existente, $nuevo] as $profesional) {
            $this->assertTrue($profesional->servicios()->whereKey($cepillado->getKey())->exists());
        }
        $this->assertFalse($existente->servicios()->whereKey($servicio->getKey())->exists());
        $this->put(route('profesionales.update-servicios', $existente->getKey()), ['servicios' => []])->assertSessionHasNoErrors();
        app(\App\Modulos\ServiciosProfesionales\Services\GestionServicios::class)->guardar(['precio_base' => '60.00'], $cepillado);
        $this->assertSame(0, $existente->servicios()->count());
    }
}
