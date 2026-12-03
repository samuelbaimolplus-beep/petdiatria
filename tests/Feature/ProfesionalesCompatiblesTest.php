<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ServiciosProfesionales\Models\Profesional;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use App\Modulos\ServiciosProfesionales\Models\TiempoEstimado;
use Illuminate\Foundation\Testing\RefreshDatabase;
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
        [, $esteticaPerro] = $this->habilitar($perro);
        [, $esteticaGato] = $this->habilitar($gato);
        [, $veterinario] = $this->habilitar($perro, 'VETERINARIA');
        foreach ([[$perro, 'ESTETICA', $esteticaPerro], [$gato, 'ESTETICA', $esteticaGato], [$perro, 'VETERINARIA', $veterinario]] as [$paciente, $tipo, $esperado]) {
            $this->getJson(route('profesionales.compatibles', ['contexto' => 'atenciones', 'id_paciente' => $paciente->getKey(), 'tipo' => $tipo]))
                ->assertOk()->assertJsonCount(1, 'profesionales')->assertJsonPath('profesionales.0.id', $esperado->getKey());
        }
    }

    public function test_exige_todos_los_servicios_y_omite_profesionales_y_asignaciones_inactivos(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create();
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

    public function test_domicilio_solo_incluye_estetica_ofrecida_a_domicilio_y_no_inventa_compatibilidad(): void
    {
        $this->ingresar();
        $paciente = Paciente::factory()->create();
        [, $domicilio] = $this->habilitar($paciente);
        $this->habilitar($paciente, 'ESTETICA', false);
        $this->habilitar($paciente, 'VETERINARIA');
        $this->getJson(route('profesionales.compatibles', ['contexto' => 'servicio_domicilio', 'id_paciente' => $paciente->getKey()]))
            ->assertOk()->assertJsonCount(1, 'profesionales')->assertJsonPath('profesionales.0.id', $domicilio->getKey());
        TiempoEstimado::query()->delete();
        $this->getJson(route('profesionales.compatibles', ['contexto' => 'servicio_domicilio', 'id_paciente' => $paciente->getKey()]))
            ->assertOk()->assertJsonCount(0, 'profesionales');
    }

    public function test_no_expone_personal_sin_permiso_del_contexto(): void
    {
        $this->ingresar('TRANSPORTE');
        $this->getJson(route('profesionales.compatibles', ['contexto' => 'atenciones', 'id_paciente' => Paciente::factory()->create()->getKey()]))->assertForbidden();
    }

    public function test_especialidad_felina_no_aparece_para_perros_aunque_tenga_un_servicio_asignado(): void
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
            ->assertOk()->assertJsonCount(2, 'profesionales')
            ->assertJsonPath('profesionales.0.id', $canino->getKey())->assertJsonPath('profesionales.1.id', $ambos->getKey());
    }
}
