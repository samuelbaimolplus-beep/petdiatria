<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\ClientesMascotas\Models\Propietario;
use App\Modulos\ClientesMascotas\Models\Raza;
use Illuminate\Database\QueryException;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Symfony\Component\Mime\Email;
use Tests\TestCase;

class CuentasClienteTest extends TestCase
{
    use RefreshDatabase;

    private function interno(string $rol): Usuario
    {
        $persona = Persona::factory()->create(['email' => fake()->unique()->safeEmail()]);
        $usuario = Usuario::factory()->create(['id_persona' => $persona->getKey()]);
        $usuario->roles()->attach(Rol::firstOrCreate(['nombre' => $rol], ['estado' => 'ACTIVO']));
        return $usuario;
    }

    private function alta(Usuario $interno): array
    {
        $resultado = $this->postJson(route('clientes.buscar-persona'), ['documento' => $interno->persona->documento])->assertOk()
            ->assertJsonPath('datos.email', $interno->persona->email);

        return $resultado->json('datos') + [
            'seleccion' => $resultado->json('seleccion'), 'nombre_usuario' => 'cliente_'.$interno->getKey(),
        ];
    }

    private function correos(): \Illuminate\Support\Collection
    {
        return Mail::mailer('array')->getSymfonyTransport()->messages()->map(fn ($m) => $m->getOriginalMessage());
    }

    private function otp(Email $mensaje): string
    {
        preg_match('/\b\d{6}\b/', $mensaje->getSubject(), $coincidencia);
        return $coincidencia[0] ?? '';
    }

    public function test_alta_habitual_sin_cuenta_y_con_cuenta_web_opcional(): void
    {
        $this->actingAs($this->interno('RECEPCION'));
        $datos = Persona::factory()->make(['email' => 'alta-normal@example.test'])->only(['documento', 'nombre', 'apellido1', 'apellido2', 'email', 'telefono', 'direccion']);
        $this->post(route('clientes.store'), $datos)->assertSessionHasNoErrors()->assertRedirect();
        $ficha = Propietario::sole();
        $this->assertFalse($ficha->persona->usuarios()->exists());
        $this->post(route('clientes.store'), array_replace($datos, [
            'documento' => '69712835', 'crear_cuenta' => true, 'nombre_usuario' => 'cliente_nuevo',
        ]))->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('usuarios', ['nombre_usuario' => 'cliente_nuevo', 'tipo_cuenta' => 'CLIENTE', 'estado' => Usuario::PENDIENTE_ACTIVACION]);
        $this->assertDatabaseCount('propietarios', 2);
        $this->assertCount(1, $this->correos());
    }

    public function test_reutiliza_la_identidad_del_personal_sin_cambiar_sus_cuentas(): void
    {
        $actor = $this->interno('ADMIN');
        $this->actingAs($actor);
        foreach (['SUPER_ADMIN', 'ADMIN', 'VETERINARIO', 'ESTETICO', 'RECEPCION'] as $rol) {
            $interno = $this->interno($rol);
            $original = (array) DB::table('usuarios')->where('id_usuario', $interno->getKey())->first();
            $datos = $this->alta($interno);
            $this->post(route('clientes.store'), $datos)->assertSessionHasNoErrors()->assertRedirect(route('clientes.show', $interno->id_persona));
            $cliente = Usuario::where('nombre_usuario', $datos['nombre_usuario'])->sole();
            $this->assertSame($original, (array) DB::table('usuarios')->where('id_usuario', $interno->getKey())->first());
            $this->assertSame($interno->id_persona, $cliente->id_persona);
            $this->assertNotSame($interno->getKey(), $cliente->getKey());
            $this->assertNotSame($interno->password_hash, $cliente->password_hash);
            $this->assertFalse($cliente->roles()->exists());
            $this->assertFalse($cliente->hasVerifiedEmail());
            $this->get(route('clientes.show', $interno->id_persona))->assertOk();
            $this->postJson(route('clientes.store'), array_replace($datos, ['nombre_usuario' => 'otra_'.$cliente->getKey()]))->assertUnprocessable()
                ->assertJsonValidationErrors('documento');
        }
        $this->assertDatabaseCount('personas', 6);
        $this->assertDatabaseCount('propietarios', 5);
    }

    public function test_reutiliza_propietario_con_mascotas_y_conserva_la_cuenta_interna(): void
    {
        $admin = $this->interno('SUPER_ADMIN');
        $interno = $this->interno('ADMIN');
        $propietario = Propietario::factory()->create(['id_persona' => $interno->id_persona]);
        $mascotas = Paciente::factory()->count(2)->create(['id_propietario' => $propietario->getKey()]);
        $estadoInterno = $interno->fresh()->getAttributes();
        $this->actingAs($admin)->withSession(['auth_password_hash' => $admin->password_hash]);

        $datos = $this->alta($interno);
        $this->post(route('clientes.store'), $datos)->assertSessionHasNoErrors()
            ->assertRedirect(route('clientes.show', $propietario));
        $cliente = Usuario::where('nombre_usuario', $datos['nombre_usuario'])->sole();
        $this->assertSame($propietario->getKey(), $cliente->id_persona);
        $this->assertSame(Usuario::PENDIENTE_ACTIVACION, $cliente->estado);
        $this->assertSame($estadoInterno, $interno->fresh()->getAttributes());
        $this->assertNotSame($interno->password_hash, $cliente->password_hash);
        $this->assertFalse($cliente->roles()->exists());
        $this->assertEqualsCanonicalizing($mascotas->modelKeys(), $propietario->pacientes()->pluck('id_paciente')->all());
        $this->assertDatabaseCount('personas', 2);
        $this->assertDatabaseCount('propietarios', 1);
        $this->assertCount(1, $this->correos());
    }

    public function test_comprueba_confirmacion_roles_simulados_y_asociaciones_incorrectas(): void
    {
        $super = $this->interno('SUPER_ADMIN');
        $recepcion = $this->interno('RECEPCION');
        $persona = $this->interno('VETERINARIO');
        $this->actingAs($super);
        $datos = $this->alta($persona);
        $ocupado = Persona::factory()->create()->documento;

        $this->postJson(route('clientes.store'), array_replace($datos, ['documento' => $ocupado, 'confirmar_cambios' => true]))
            ->assertUnprocessable()->assertJsonValidationErrors('documento');
        $this->postJson(route('clientes.store'), array_replace($datos, ['seleccion' => 'falsa']))
            ->assertUnprocessable()->assertJsonValidationErrors('seleccion');
        $this->withSession(['auth_password_hash' => $recepcion->password_hash])->actingAs($recepcion)->postJson(route('clientes.buscar-persona'), ['documento' => $datos['documento']])->assertForbidden();
        $this->postJson(route('clientes.store'), $datos)->assertForbidden();
        $this->postJson(route('clientes.store'), collect($datos)->except('seleccion')->all())->assertUnprocessable()
            ->assertJsonValidationErrors('documento');
        $this->withSession(['auth_password_hash' => $super->password_hash])->actingAs($super)->post(route('demo.switch-role'), ['role' => 'RECEPCION'])->assertRedirect(route('dashboard'));
        $this->postJson(route('clientes.buscar-persona'), ['documento' => $datos['documento']])->assertForbidden();
        $this->postJson(route('clientes.store'), $datos)->assertForbidden();
        $this->post(route('demo.switch-role'), ['role' => 'SUPER_ADMIN'])->assertRedirect(route('dashboard'));

        $cambios = array_replace($datos, ['documento' => '80000100', 'email' => 'nuevo@example.com', 'telefono' => '+591 75555555']);
        $this->postJson(route('clientes.store'), $cambios)->assertUnprocessable()->assertJsonValidationErrors('confirmar_cambios');
        $this->post(route('clientes.store'), $cambios + ['confirmar_cambios' => true])->assertSessionHasNoErrors();
        $this->assertSame('80000100', $persona->persona()->first()->documento);
        $this->assertSame($datos['email'], $persona->fresh()->correoDeSeguridad());
        $this->assertSame('nuevo@example.com', $this->correos()->sole()->getTo()[0]->getAddress());
        $this->assertDatabaseHas('auditoria_logs', ['accion' => 'MODIFICAR_IDENTIDAD_COMPARTIDA']);
    }

    public function test_activacion_solo_una_vez_y_portal_limitado_a_la_cuenta_cliente_y_sus_mascotas(): void
    {
        $interno = $this->interno('SUPER_ADMIN');
        $this->actingAs($interno)->get(route('portal.index'))->assertForbidden();
        $datos = $this->alta($interno);
        $this->post(route('clientes.store'), $datos)->assertSessionHasNoErrors();
        $cliente = Usuario::where('nombre_usuario', $datos['nombre_usuario'])->sole();
        $hashInterno = $interno->password_hash;
        preg_match('~https?://\S+~', $this->correos()->sole()->getTextBody(), $m);
        $this->assertArrayHasKey(0, $m);
        $this->post(route('logout'));
        $this->post(route('login.post'), ['nombre_usuario' => $cliente->nombre_usuario, 'password' => 'password'])
            ->assertSessionHasErrors('credenciales');
        $this->assertGuest();
        $this->get($m[0])->assertOk();
        $password = ['password' => 'Propia01!Test', 'password_confirmation' => 'Propia01!Test'];
        $this->post($m[0], $password)->assertRedirect(route('login'));
        $this->post($m[0], $password)->assertForbidden();
        $this->assertSame($hashInterno, $interno->fresh()->password_hash);
        $this->assertTrue(Hash::check($password['password'], $cliente->fresh()->password_hash));
        $this->post(route('login.post'), ['nombre_usuario' => $cliente->nombre_usuario, 'password' => $password['password']])->assertRedirect(route('portal.index'));

        $cliente->roles()->attach($interno->roles()->first());
        $this->assertFalse($cliente->fresh()->canAccessModule('usuarios'));
        $this->get(route('usuarios.index'))->assertForbidden();
        $this->getJson('/api/v1/usuarios')->assertForbidden();
        $this->get(route('portal.index'))->assertOk();
        $raza = Raza::factory()->create();
        $ajeno = Paciente::factory()->create();
        $this->get(route('portal.mascota', $ajeno))->assertForbidden();
        $this->get(route('portal.carnet', $ajeno))->assertForbidden();
        $this->post(route('portal.mascotas.registrar'), ['nombre' => 'Mascota propia', 'id_raza' => $raza->getKey(), 'sexo' => 'MACHO', 'id_propietario' => $ajeno->id_propietario])
            ->assertSessionHasNoErrors()->assertRedirect();
        $this->assertDatabaseHas('pacientes', ['nombre' => 'Mascota propia', 'id_propietario' => $cliente->id_persona]);

        $this->post(route('logout'));
        $this->post(route('login.post'), ['nombre_usuario' => $interno->nombre_usuario, 'password' => 'password'])->assertRedirect(route('dashboard'));
        $this->post(route('clientes.mascotas.store', $ajeno->id_propietario), [
            'nombre' => 'Mascota ajena', 'id_raza' => $raza->getKey(), 'sexo' => 'HEMBRA', 'estado' => 'ACTIVO',
        ])->assertSessionHasNoErrors();
        $this->assertDatabaseHas('pacientes', ['nombre' => 'Mascota ajena', 'id_propietario' => $ajeno->id_propietario]);
    }

    public function test_recuperacion_no_elige_una_cuenta_arbitraria_y_los_codigos_son_independientes(): void
    {
        $interno = $this->interno('VETERINARIO');
        $cliente = Usuario::factory()->create(['id_persona' => $interno->id_persona, 'tipo_cuenta' => Usuario::CLIENTE]);
        $this->post(route('password.email'), ['identificador' => $interno->correoDeSeguridad()])->assertRedirect(route('password.otp'));
        $this->assertCount(0, $this->correos());
        $this->post(route('password.email'), ['identificador' => $interno->nombre_usuario])->assertRedirect(route('password.otp'));
        $codigoInterno = $this->otp($this->correos()->last());
        $this->post(route('password.email'), ['identificador' => $cliente->nombre_usuario])->assertRedirect(route('password.otp'));
        $codigoCliente = $this->otp($this->correos()->last());
        $this->assertDatabaseCount('password_reset_tokens', 2);

        $nuevo = ['password' => 'Recuperada01!', 'password_confirmation' => 'Recuperada01!'];
        if ($codigoInterno !== $codigoCliente) {
            $this->post(route('password.update'), $nuevo + ['otp' => $codigoInterno])->assertSessionHasErrors('otp');
        }
        $this->post(route('password.update'), $nuevo + ['otp' => $codigoCliente])->assertRedirect(route('login'));
        $this->assertSame($interno->password_hash, $interno->fresh()->password_hash);
        $this->assertTrue(Hash::check($nuevo['password'], $cliente->fresh()->password_hash));

        $this->withSession(['password_reset_user_id' => $interno->getKey(), 'password_reset_iniciado' => true])
            ->post(route('password.update'), $nuevo + ['otp' => $codigoInterno])->assertRedirect(route('login'));
        $this->assertTrue(Hash::check($nuevo['password'], $interno->fresh()->password_hash));
    }

    public function test_resend_de_prueba_mantiene_pendiente_a_un_destinatario_no_autorizado(): void
    {
        config([
            'mail.default' => 'resend',
            'mail.mailers.resend.transport' => 'array',
            'mail.from.address' => 'onboarding@resend.dev',
            'services.n8n.otp_allowed_email' => 'autorizado@example.test',
        ]);
        $actor = $this->interno('SUPER_ADMIN');
        $persona = $this->interno('ADMIN');
        $this->actingAs($actor);
        $datos = $this->alta($persona);
        $this->post(route('clientes.store'), $datos)->assertSessionHasNoErrors()->assertSessionHas('warning');
        $cliente = Usuario::where('nombre_usuario', $datos['nombre_usuario'])->sole();
        $this->assertNull($cliente->email_verification_token);
        $this->assertSame(Usuario::PENDIENTE_ACTIVACION, $cliente->estado);
        $this->assertCount(0, Mail::mailer('resend')->getSymfonyTransport()->messages());
    }

    public function test_postgresql_rechaza_otras_cuentas_del_mismo_tipo_y_tipos_invalidos(): void
    {
        $interno = $this->interno('ADMIN');
        Usuario::factory()->create(['id_persona' => $interno->id_persona, 'tipo_cuenta' => 'CLIENTE']);
        foreach (['CLIENTE' => '23505', 'INTERNO' => '23505', 'OTRO' => '23514'] as $tipo => $codigo) {
            try {
                DB::transaction(fn () => Usuario::factory()->create(['id_persona' => $interno->id_persona, 'tipo_cuenta' => $tipo]));
                $this->fail('PostgreSQL aceptó un tipo de cuenta inválido o duplicado.');
            } catch (QueryException $e) {
                $this->assertSame($codigo, $e->getCode());
            }
        }
    }
}
