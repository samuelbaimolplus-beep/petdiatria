<?php

namespace Tests\Feature;

use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\ClientesMascotas\Models\Paciente;
use App\Modulos\Integraciones\Models\ContactoRecepcionN8n;
use App\Modulos\Integraciones\Models\VerificacionN8n;
use Illuminate\Support\Facades\DB;
use Tests\TestCase;

class ConversacionRecepcionPostgresTest extends TestCase
{
    public function test_recepcion_asigna_recibe_y_cierra_sin_duplicar_mensajes(): void
    {
        if (config('database.default') !== 'pgsql') {
            $this->markTestSkipped('Requiere el perfil PostgreSQL de pruebas con su esquema incremental aplicado.');
        }

        config([
            'mail.default' => 'log',
            'services.n8n.token' => 'token-local-conversacion',
            'services.n8n.recepcion_chat_activo' => true,
            'services.n8n.recordatorios_activos' => false,
        ]);
        DB::beginTransaction();
        try {
            $api = '/api/integraciones/n8n';
            $canal = 'telegram:'.random_int(9000010000000, 9000090000000);
            $propietario = Paciente::factory()->create()->propietario;
            $token = bin2hex(random_bytes(32));
            VerificacionN8n::create([
                'id_propietario' => $propietario->getKey(), 'canal_id' => $canal, 'codigo_hash' => str_repeat('0', 64),
                'expira_en' => now(), 'verificado_en' => now(), 'sesion_hash' => hash('sha256', $token),
                'sesion_expira_en' => now()->addMinutes(30),
            ]);

            $this->withToken('token-local-conversacion')->withHeaders(['X-Petdiatria-Sesion' => $token, 'X-Petdiatria-Canal' => $canal]);
            $this->postJson($api.'/recepcion', ['motivo' => 'Necesito ayuda de recepción.', 'clave' => 'contacto-inicial'])->assertAccepted();
            $contacto = ContactoRecepcionN8n::where('id_propietario', $propietario->getKey())->sole();
            $ruta = fn (string $accion) => route('citas.contactos-n8n.'.$accion, $contacto);

            $rol = Rol::firstOrCreate(['nombre' => 'SUPER_ADMIN'], ['estado' => 'ACTIVO']);
            $recepcionista = Usuario::factory()->create();
            $recepcionista->roles()->attach($rol);
            $segundo = Usuario::factory()->create();
            $segundo->roles()->attach($rol);
            $this->actingAs($recepcionista)->withSession(['auth_password_hash' => $recepcionista->password_hash]);
            $this->get($ruta('show'))->assertOk()->assertSee('Iniciar atención');
            $this->assertSame('PENDIENTE', $contacto->refresh()->estado_chat);
            $this->post($ruta('atender'))->assertRedirect($ruta('show'));
            $this->assertNull($contacto->refresh()->atendido_en);

            $this->actingAs($segundo)->withSession(['auth_password_hash' => $segundo->password_hash]);
            $this->post($ruta('atender'))->assertSessionHasErrors('conversacion');
            $this->assertSame($recepcionista->getKey(), $contacto->refresh()->id_recepcionista);

            $entrada = ['canal_id' => $canal, 'evento' => '42', 'texto' => 'Mensaje para recepción.'];
            for ($intento = 0; $intento < 2; $intento++) {
                $this->postJson($api.'/recepcion/mensajes/entrada', $entrada)->assertOk()->assertExactJson(['derivado' => true]);
            }
            $mensaje = $contacto->mensajes()->where('remitente', 'PROPIETARIO')->sole();
            $this->assertNull($mensaje->leido_en);

            $this->actingAs($recepcionista)->withSession(['auth_password_hash' => $recepcionista->password_hash]);
            $this->get($ruta('mensajes'))->assertOk()->assertSee('Mensaje para recepción.')->assertSee('Sin leer');
            $this->post($ruta('leer'), ['mensajes' => [$mensaje->getKey()]])->assertRedirect();
            $this->assertNotNull($mensaje->refresh()->leido_en);
            $this->post($ruta('cerrar'))->assertRedirect($ruta('show'));
            $this->assertSame('CERRADA', $contacto->refresh()->estado_chat);
            $this->postJson($api.'/recepcion/mensajes/entrada', array_replace($entrada, ['evento' => '43', 'texto' => '/menu']))
                ->assertOk()->assertExactJson(['derivado' => false]);
        } finally {
            DB::rollBack();
        }
    }
}
