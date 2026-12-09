<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Cuenta;
use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\AgendaAtencion\Models\AtencionServicio;
use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\ServiciosProfesionales\Models\Servicio;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class RegistroPropietariosDescuentosTest extends TestCase
{
    use RefreshDatabase;

    private function ingresar(string $rol): void
    {
        $usuario = Usuario::factory()->create(['estado' => 'ACTIVO']);
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => $rol], ['estado' => 'ACTIVO']));
        $this->actingAs($usuario)->withSession(['auth_password_hash' => $usuario->password_hash]);
    }

    private function datosCliente(string $documento): array
    {
        return [
            'documento' => $documento, 'nombre' => 'Nombre original', 'apellido1' => 'Apellido original',
            'telefono' => '70000000', 'email' => 'original@example.test', 'direccion' => 'Dirección original',
        ];
    }

    public static function duplicados(): array
    {
        return [
            'CU05-P02' => [[]],
            'CU05-P03' => [['nombre' => 'Nombre de reemplazo']],
            'CU05-P04' => [['nombre' => 'Otro nombre', 'apellido1' => 'Otro apellido',
                'telefono' => '71000000', 'email' => 'otro@example.test', 'direccion' => 'Otra dirección']],
        ];
    }

    #[DataProvider('duplicados')]
    public function test_no_se_puede_volver_a_registrar_un_documento(array $cambios): void
    {
        $this->ingresar('RECEPCION');
        $datos = $this->datosCliente('CI-TEST-05');
        $this->post(route('clientes.store'), $datos)->assertSessionHasNoErrors()->assertRedirect();
        $persona = Persona::where('documento', $datos['documento'])->sole();
        $this->assertDatabaseHas('propietarios', ['id_persona' => $persona->getKey()]);
        $this->assertDatabaseHas('cuentas', ['id_propietario' => $persona->getKey()]);
        $antes = $persona->getAttributes();
        $cuentas = DB::table('cuentas')->get()->all();
        $personas = Persona::count();

        $this->from(route('clientes.index'))->post(route('clientes.store'), array_replace($datos, $cambios))
            ->assertRedirect(route('clientes.index'))
            ->assertSessionHasErrors(['documento' => 'Ya existe una persona registrada con ese documento de identidad.']);

        $this->assertSame($antes, $persona->fresh()->getAttributes());
        $this->assertDatabaseCount('personas', $personas);
        $this->assertDatabaseCount('propietarios', 1);
        $this->assertEquals($cuentas, DB::table('cuentas')->get()->all());
    }

    public function test_edicion_puede_conservar_su_documento_pero_no_usar_otro(): void
    {
        $this->ingresar('RECEPCION');
        $datos = $this->datosCliente('CI-TEST-A');
        $otro = $this->datosCliente('CI-TEST-B');
        $this->post(route('clientes.store'), $datos)->assertSessionHasNoErrors();
        $this->post(route('clientes.store'), $otro)->assertSessionHasNoErrors();
        $persona = Persona::where('documento', $datos['documento'])->sole();
        $ruta = route('clientes.update', $persona->getKey());

        $editados = array_replace($datos, ['nombre' => 'Nombre editado']);
        $this->putJson($ruta, $editados)->assertOk();
        $this->assertDatabaseHas('personas', $editados);
        $this->putJson($ruta, array_replace($otro, ['nombre' => 'Nombre rechazado']))
            ->assertUnprocessable()->assertJsonValidationErrors('documento');
        $this->assertDatabaseHas('personas', $editados);
        $this->assertDatabaseHas('personas', $otro);
        $this->assertDatabaseCount('propietarios', 2);
        $this->assertDatabaseCount('cuentas', 2);
    }

    public function test_api_rechaza_documento_y_propietario_duplicados(): void
    {
        $this->ingresar('RECEPCION');
        $datos = $this->datosCliente('CI-TEST-API');
        $personaId = $this->postJson('/api/v1/personas', $datos)->assertCreated()->json('data.id');
        $this->postJson('/api/v1/propietarios', ['id_persona' => $personaId])->assertCreated();
        $this->postJson('/api/v1/propietarios', ['id_persona' => $personaId])
            ->assertUnprocessable()->assertJsonValidationErrors('id_persona');
        $this->postJson('/api/v1/personas', array_replace($datos, ['nombre' => 'Nombre rechazado']))
            ->assertUnprocessable()->assertJsonValidationErrors('documento');
        $this->assertDatabaseHas('personas', $datos);
        $this->assertDatabaseCount('propietarios', 1);
    }

    public function test_api_cargos_rechaza_descuento_excesivo_o_sin_autorizacion(): void
    {
        $this->ingresar('RECEPCION');
        $this->post(route('clientes.store'), $this->datosCliente('CI-CARGO'))->assertSessionHasNoErrors();
        $ruta = '/api/v1/cargos';
        $datos = ['id_cuenta' => Cuenta::sole()->getKey(), 'monto' => '70.00', 'descuento' => '0.01'];
        $this->postJson($ruta, $datos)->assertUnprocessable()->assertJsonValidationErrors('descuento');
        $this->assertDatabaseCount('cargos', 0);

        $this->ingresar('SUPER_ADMIN');
        $this->postJson($ruta, array_replace($datos, ['descuento' => '70.01']))
            ->assertUnprocessable()->assertJsonValidationErrors('descuento');
        $this->assertDatabaseCount('cargos', 0);
        $id = $this->postJson($ruta, array_replace($datos, ['descuento' => '70.00']))
            ->assertCreated()->json('data.id');
        $this->patchJson($ruta.'/'.$id, ['monto' => '69.99'])
            ->assertUnprocessable()->assertJsonValidationErrors('descuento');
        $this->assertDatabaseHas('cargos', ['id_cargo' => $id, 'monto' => 70, 'descuento' => 70]);
    }

    private function atencionConServicios(): array
    {
        $atencion = Atencion::factory()->create(['id_cita' => null, 'estado' => 'EN_CURSO', 'total_final' => 230]);
        $previo = Servicio::factory()->create(['estado' => 'ACTIVO', 'categoria' => 'VETERINARIA', 'precio_base' => 230]);
        AtencionServicio::create([
            'id_atencion' => $atencion->getKey(), 'id_servicio' => $previo->getKey(),
            'cantidad' => 1, 'precio_unitario' => '230.00', 'descuento' => 0,
        ]);
        $nuevo = Servicio::factory()->create(['estado' => 'ACTIVO', 'categoria' => 'VETERINARIA', 'precio_base' => 70]);

        return [$atencion, $nuevo];
    }

    public function test_cu32_p02_valida_descuento_de_linea_con_administrador_y_preserva_los_230(): void
    {
        $this->ingresar('ADMIN');
        [$atencion, $servicio] = $this->atencionConServicios();
        $ruta = route('atenciones.servicios.store', $atencion);
        $base = ['id_servicio' => $servicio->getKey(), 'cantidad' => 1];
        $mensaje = 'El descuento no puede superar el importe del servicio ni ser negativo.';

        foreach (['9999.00', '70.01', '-0.01', '0.001'] as $descuento) {
            $this->post($ruta, $base + ['descuento' => $descuento])
                ->assertRedirect()->assertSessionHasErrors('descuento')
                ->when($descuento === '9999.00', fn ($response) => $response->assertSessionHasErrors(['descuento' => $mensaje]));
            $this->assertDatabaseCount('atencion_servicios', 1);
            $this->assertEquals(230, $atencion->fresh()->total_final);
        }
        $this->post($ruta, array_replace($base, ['cantidad' => '1.5']))->assertSessionHasErrors('cantidad');
        $this->assertDatabaseCount('atencion_servicios', 1);
        $this->assertEquals(230, $atencion->fresh()->total_final);

        $this->ingresar('RECEPCION');
        $this->post($ruta, $base + ['descuento' => '0.01'])->assertSessionHasErrors([
            'descuento' => 'El descuento requiere autorización de un administrador o superadministrador.',
        ]);
        $this->assertDatabaseCount('atencion_servicios', 1);
        $this->assertEquals(230, $atencion->fresh()->total_final);

        $this->ingresar('SUPER_ADMIN');
        $this->post($ruta, $base + ['descuento' => '70.00'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseCount('atencion_servicios', 2);
        $this->assertEquals(230, $atencion->fresh()->total_final);
        $this->post($ruta, $base + ['descuento' => '69.99'])->assertSessionHasNoErrors()->assertRedirect();
        $this->assertEquals(230.01, $atencion->fresh()->total_final);
    }

    public function test_api_valida_al_agregar_y_al_editar_y_actualiza_el_total_en_centavos(): void
    {
        $this->ingresar('SUPER_ADMIN');
        [$atencion, $servicio] = $this->atencionConServicios();
        $ruta = '/api/v1/atencion_servicios';
        $base = ['id_atencion' => $atencion->getKey(), 'id_servicio' => $servicio->getKey(),
            'cantidad' => 2, 'precio_unitario' => '70.00'];
        $this->postJson($ruta, $base + ['descuento' => '140.01'])
            ->assertUnprocessable()->assertJsonValidationErrors('descuento');
        $this->postJson($ruta, array_replace($base, ['precio_unitario' => '-1.00']))
            ->assertUnprocessable()->assertJsonValidationErrors('precio_unitario');
        $this->assertDatabaseCount('atencion_servicios', 1);
        $this->assertEquals(230, $atencion->fresh()->total_final);

        $this->ingresar('RECEPCION');
        $this->postJson($ruta, array_replace($base, ['precio_unitario' => 0]))
            ->assertUnprocessable()->assertJsonValidationErrors('precio_unitario');
        $this->assertDatabaseCount('atencion_servicios', 1);
        $this->assertEquals(230, $atencion->fresh()->total_final);

        $this->ingresar('SUPER_ADMIN');

        $this->postJson($ruta, $base + ['descuento' => '139.99'])->assertCreated();
        $linea = AtencionServicio::where('id_servicio', $servicio->getKey())->sole();
        $this->assertEquals(230.01, $atencion->fresh()->total_final);
        $antes = $linea->getAttributes();

        $this->patchJson($ruta.'/'.$linea->getKey(), ['cantidad' => 1])
            ->assertUnprocessable()->assertJsonValidationErrors('descuento');
        $this->assertSame($antes, $linea->fresh()->getAttributes());
        $this->assertEquals(230.01, $atencion->fresh()->total_final);
        $this->patchJson($ruta.'/'.$linea->getKey(), ['cantidad' => 1, 'descuento' => '70.00'])->assertOk();
        $this->assertEquals(230, $atencion->fresh()->total_final);
        $this->assertDatabaseHas('atencion_servicios', ['id_atencion_servicio' => $linea->getKey(), 'cantidad' => 1, 'descuento' => 70]);
    }
}
