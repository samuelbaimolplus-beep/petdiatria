<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\ClientesMascotas\Models\Raza;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class SelectorPacientesTest extends TestCase
{
    use RefreshDatabase;

    private function sesion(string $rol): void
    {
        $usuario = Usuario::factory()->create(['tipo_cuenta' => $rol === 'CLIENTE' ? 'CLIENTE' : 'INTERNO']);
        if ($rol !== 'CLIENTE') {
            $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => $rol], ['estado' => 'ACTIVO']));
        }
        $this->actingAs($usuario)->withSession(['auth_password_hash' => $usuario->password_hash]);
    }

    public function test_busca_por_nombre_propietario_carnet_y_codigo_sin_cargar_todo_el_catalogo(): void
    {
        if (DB::connection()->getDriverName() !== 'pgsql') {
            $this->markTestSkipped('La búsqueda se verifica en PostgreSQL.');
        }
        $this->sesion('SUPER_ADMIN');
        $persona = Persona::factory()->create(['nombre' => 'Lucás', 'apellido1' => 'Méndoza', 'apellido2' => 'Peña', 'documento' => '98765432']);
        $propietario = Propietario::factory()->create(['id_persona' => $persona->getKey()]);
        $raza = Raza::factory()->create(['nombre' => 'Labrador']);
        $paciente = Paciente::factory()->create(['nombre' => 'Máx', 'id_propietario' => $propietario->getKey(), 'id_raza' => $raza->getKey()]);
        $otro = Paciente::factory()->create(['nombre' => 'Max', 'id_raza' => $raza->getKey()]);
        $inactivo = Paciente::factory()->create(['nombre' => 'Max Inactivo', 'estado' => 'FALLECIDO', 'id_propietario' => $propietario->getKey()]);
        Paciente::factory()->count(17)->create(['nombre' => 'Mascota paginada', 'id_propietario' => $propietario->getKey(), 'id_raza' => $raza->getKey()]);

        $url = route('pacientes.seleccion', 'citas');
        $this->postJson($url, ['q'=>'MAX'])->assertOk()->assertJsonCount(2, 'resultados')
            ->assertJsonFragment(['id' => $otro->getKey()])
            ->assertJsonFragment(['id' => $paciente->getKey(), 'propietario' => 'Lucás Méndoza Peña', 'documento' => '98765432', 'subtitulo' => 'Labrador'])
            ->assertJsonMissing(['id' => $inactivo->getKey()]);
        foreach (['lucas mendoza pena max', '76543 max', '#'.$paciente->getKey().' max'] as $q) {
            $this->postJson($url, ['q'=>$q])->assertOk()->assertJsonCount(1, 'resultados')->assertJsonPath('resultados.0.id', $paciente->getKey());
        }
        $this->postJson($url, ['q'=>'%_'])->assertOk()->assertJsonCount(0, 'resultados');
        $this->postJson($url, ['q'=>'paginada'])->assertOk()->assertJsonCount(15, 'resultados')->assertJsonPath('mas', true);
        $this->postJson($url, ['q'=>'paginada', 'pagina'=>2])->assertOk()->assertJsonCount(2, 'resultados')->assertJsonPath('mas', false);

        $this->get(route('citas.index', ['id_paciente'=>$paciente->getKey()]))->assertOk()
            ->assertSee('data-titulo="Máx"', false)->assertDontSee('Mascota paginada');
        $sinPropietario = Paciente::factory()->create(['nombre'=>'Sin propietario de prueba', 'id_propietario'=>null]);
        $this->postJson(route('pacientes.seleccion', 'domicilios'), ['q'=>$sinPropietario->nombre])
            ->assertOk()->assertJsonCount(0, 'resultados');
        $this->postJson(route('citas.store'), ['id_paciente'=>$inactivo->getKey()])
            ->assertUnprocessable()->assertJsonValidationErrors('id_paciente');
    }

    public function test_el_buscador_exige_permiso_del_contexto_y_excluye_cuentas_cliente(): void
    {
        $url = route('pacientes.seleccion', 'citas');
        $this->postJson($url)->assertUnauthorized();
        foreach (['CLIENTE', 'TRANSPORTE'] as $rol) {
            $this->sesion($rol);
            $this->postJson($url)->assertForbidden();
        }
        $this->sesion('SUPER_ADMIN');
        Rol::firstOrCreate(['nombre' => 'TRANSPORTE'], ['estado' => 'ACTIVO']);
        $this->post(route('demo.switch-role'), ['role' => 'TRANSPORTE'])->assertRedirect(route('dashboard'));
        $this->postJson($url)->assertForbidden();
    }
}
