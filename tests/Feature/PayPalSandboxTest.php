<?php

namespace Tests\Feature;

use App\Mail\EnlacePagoPayPal;
use App\Modulos\AdministracionSeguridad\Models\Rol;
use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AgendaAtencion\Models\Atencion;
use App\Modulos\CajaPagos\Models\DetallePago;
use App\Modulos\CajaPagos\Models\MetodoPago;
use App\Modulos\CajaPagos\Models\PagoAtencion;
use App\Modulos\CajaPagos\Models\PagoPayPal;
use App\Modulos\CajaPagos\Services\PagoPayPalService;
use Illuminate\Foundation\Testing\RefreshDatabase;
use Illuminate\Http\Client\Request as ClientRequest;
use Illuminate\Support\Facades\Http;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;
use PHPUnit\Framework\Attributes\DataProvider;
use Tests\TestCase;

class PayPalSandboxTest extends TestCase
{
    use RefreshDatabase;

    private const API = 'https://api-m.sandbox.paypal.com';

    protected function setUp(): void
    {
        parent::setUp();
        config([
            'paypal.enabled' => true,
            'paypal.client_id' => 'client-id-sandbox-ficticio',
            'paypal.secret' => 'secret-sandbox-ficticio',
            'paypal.webhook_id' => 'webhook-sandbox-ficticio',
            // Tasa arbitraria exclusivamente para comprobar la aritmética de prueba.
            'paypal.bob_per_usd' => '10.000000',
        ]);
        Http::preventStrayRequests();
    }

    public function test_crear_enlace_fija_moneda_e_importe_en_servidor_sin_registrar_ingreso(): void
    {
        $this->fakePayPal();
        $usuario = Usuario::factory()->create();
        $atencion = $this->atencion();

        $intento = app(PagoPayPalService::class)->crear($atencion, '35.00', $usuario->id_usuario, 'Observación privada de caja');

        $this->assertSame('35.00', $intento->monto_bob);
        $this->assertSame('3.50', $intento->monto_usd);
        $this->assertEquals(10, $intento->tipo_cambio);
        $this->assertSame('5O190127TN364715T', $intento->proveedor_order_id);
        $this->assertSame('https://www.sandbox.paypal.com/checkoutnow?token=5O190127TN364715T', $intento->approval_url);
        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseCount('detalle_pagos', 0);
        $this->assertDatabaseCount('pago_atencions', 0);
        Http::assertSent(function (ClientRequest $request) use ($intento): bool {
            if ($request->url() !== self::API.'/v2/checkout/orders' || $request->method() !== 'POST') {
                return false;
            }
            $unit = $request['purchase_units'][0];

            return $unit['amount']['currency_code'] === 'USD'
                && $unit['amount']['value'] === '3.50'
                && $unit['custom_id'] === $intento->id
                && $unit['reference_id'] === $intento->id
                && ! str_contains($request->body(), 'Observación privada de caja')
                && $request->hasHeader('PayPal-Request-Id', $intento->id);
        });
    }

    #[DataProvider('montosInvalidos')]
    public function test_no_crea_orden_para_importes_invalidos_o_superiores_al_saldo(string $monto): void
    {
        Http::fake();
        $usuario = Usuario::factory()->create();
        $atencion = $this->atencion();

        try {
            app(PagoPayPalService::class)->crear($atencion, $monto, $usuario->id_usuario);
            $this->fail('El importe inválido debe rechazarse antes de llamar a PayPal.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }

        $this->assertDatabaseCount('pagos', 0);
        Http::assertNothingSent();
    }

    public static function montosInvalidos(): array
    {
        return [['0.00'], ['-1.00'], ['100.01'], ['0.001']];
    }

    public function test_confirmacion_repetida_registra_un_solo_cobro_y_abono(): void
    {
        $this->fakePayPal();
        $usuario = Usuario::factory()->create();
        $atencion = $this->atencion();
        $service = app(PagoPayPalService::class);
        $intento = $service->crear($atencion, '35.00', $usuario->id_usuario);

        $service->sincronizar($intento);
        $service->sincronizar($intento->fresh());

        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseCount('detalle_pagos', 1);
        $this->assertDatabaseCount('pago_atencions', 1);
        $this->assertDatabaseHas('pagos_paypal', ['id' => $intento->id, 'estado' => 'COMPLETADO', 'proveedor_capture_id' => '3C679366HH908993F']);
        $this->assertEquals(35, DetallePago::first()->monto);
        $this->assertEquals(35, PagoAtencion::first()->monto_aplicado);
        $this->assertEquals(65, $atencion->fresh()->saldo_pendiente);
        $this->assertSame(1, Http::recorded(fn (ClientRequest $request) => str_ends_with($request->url(), '/capture'))->count());
    }

    #[DataProvider('ordenesAlteradas')]
    public function test_rechaza_datos_remotos_que_no_corresponden_al_intento(string $campo): void
    {
        $this->fakePayPal($campo);
        $usuario = Usuario::factory()->create();
        $intento = app(PagoPayPalService::class)->crear($this->atencion(), '35.00', $usuario->id_usuario);

        try {
            app(PagoPayPalService::class)->sincronizar($intento);
            $this->fail('Una orden ajena o con importe alterado no debe aceptarse.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }

        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseCount('pago_atencions', 0);
        Http::assertNotSent(fn (ClientRequest $request) => str_ends_with($request->url(), '/capture'));
    }

    public static function ordenesAlteradas(): array
    {
        return [['monto'], ['moneda'], ['custom_id'], ['reference_id'], ['order_id']];
    }

    #[DataProvider('capturasAlteradas')]
    public function test_no_registra_captura_con_importe_moneda_finalidad_o_comercio_inconsistente(string $campo): void
    {
        $this->fakePayPal($campo);
        $usuario = Usuario::factory()->create();
        $intento = app(PagoPayPalService::class)->crear($this->atencion(), '35.00', $usuario->id_usuario);

        try {
            app(PagoPayPalService::class)->sincronizar($intento);
            $this->fail('Una captura inconsistente requiere revisión antes de registrar el ingreso.');
        } catch (ValidationException $exception) {
            $this->assertNotEmpty($exception->errors());
        }

        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseCount('detalle_pagos', 0);
        $this->assertDatabaseCount('pago_atencions', 0);
    }

    public static function capturasAlteradas(): array
    {
        return [['capture_monto'], ['capture_moneda'], ['capture_final'], ['payee_cambio']];
    }

    public function test_captura_pendiente_no_se_cuenta_como_ingreso(): void
    {
        $this->fakePayPal(null, 'PENDING');
        $usuario = Usuario::factory()->create();
        $intento = app(PagoPayPalService::class)->crear($this->atencion(), '35.00', $usuario->id_usuario);

        app(PagoPayPalService::class)->sincronizar($intento);

        $this->assertDatabaseCount('pagos', 0);
        $this->assertDatabaseCount('detalle_pagos', 0);
        $this->assertDatabaseHas('pagos_paypal', ['id' => $intento->id, 'estado' => 'PENDIENTE']);
    }

    public function test_ingreso_verificado_con_saldo_modificado_requiere_revision_sin_sobreaplicar(): void
    {
        $this->fakePayPal();
        $usuario = Usuario::factory()->create();
        $atencion = $this->atencion();
        $intento = app(PagoPayPalService::class)->crear($atencion, '35.00', $usuario->id_usuario);
        // Representa un ajuste o cobro concurrente después de generar el enlace.
        $atencion->update(['total_final' => 10]);

        app(PagoPayPalService::class)->sincronizar($intento);

        $this->assertDatabaseCount('pagos', 1);
        $this->assertEquals(35, DetallePago::first()->monto);
        $this->assertDatabaseCount('pago_atencions', 0);
        $this->assertDatabaseHas('pagos_paypal', ['id' => $intento->id, 'estado' => 'REVISION']);
        $this->assertNotEmpty($intento->fresh()->detalle_revision);
    }

    public function test_no_se_puede_generar_cobro_sin_configuracion_completa(): void
    {
        config(['paypal.bob_per_usd' => null]);
        Http::fake();
        $usuario = Usuario::factory()->create();

        try {
            app(PagoPayPalService::class)->crear($this->atencion(), '35.00', $usuario->id_usuario);
            $this->fail('La tasa de prueba debe configurarse explícitamente.');
        } catch (ValidationException|\RuntimeException $exception) {
            $this->assertNotEmpty($exception->getMessage());
        }

        Http::assertNothingSent();
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_webhook_con_firma_invalida_no_consulta_orden_ni_escribe_ingresos(): void
    {
        Http::fake([
            self::API.'/v1/oauth2/token' => Http::response(['access_token' => 'token-ficticio', 'expires_in' => 300]),
            self::API.'/v1/notifications/verify-webhook-signature' => Http::response(['verification_status' => 'FAILURE']),
        ]);

        $response = $this->postJson('/pagos/paypal/webhook', $this->evento(), $this->webhookHeaders());

        $this->assertContains($response->status(), [400, 403]);
        $this->assertDatabaseCount('pagos', 0);
        Http::assertNotSent(fn (ClientRequest $request) => str_contains($request->url(), '/v2/checkout/orders'));
        $this->assertFalse($response->headers->has('Set-Cookie'));
    }

    public function test_webhook_verificado_repetido_consulta_orden_y_registra_un_solo_ingreso(): void
    {
        $this->fakePayPal();
        $usuario = Usuario::factory()->create();
        $intento = app(PagoPayPalService::class)->crear($this->atencion(), '35.00', $usuario->id_usuario);
        $event = $this->evento();
        // La notificación no es la fuente del importe: se obtiene de la orden autenticada.
        $event['resource']['amount'] = ['currency_code' => 'EUR', 'value' => '999.00'];

        $primero = $this->postJson('/pagos/paypal/webhook', $event, $this->webhookHeaders());
        $segundo = $this->postJson('/pagos/paypal/webhook', $event, $this->webhookHeaders());

        $primero->assertNoContent();
        $segundo->assertNoContent();
        $this->assertFalse($primero->headers->has('Set-Cookie'));
        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseCount('pago_atencions', 1);
        $this->assertDatabaseHas('detalle_pagos', ['monto' => 35, 'referencia' => 'SANDBOX:3C679366HH908993F']);
        $this->assertDatabaseHas('pagos_paypal', ['id' => $intento->id, 'estado' => 'COMPLETADO']);
        $this->assertSame(2, Http::recorded(fn (ClientRequest $request) => str_ends_with($request->url(), '/verify-webhook-signature'))->count());
        Http::assertSent(fn (ClientRequest $request) => $request->method() === 'GET'
            && $request->url() === self::API.'/v2/checkout/orders/5O190127TN364715T');
    }

    public function test_retorno_valido_confirma_pago_sin_sesion_y_rechaza_token_de_otra_orden(): void
    {
        $this->fakePayPal();
        $usuario = Usuario::factory()->create();
        $intento = app(PagoPayPalService::class)->crear($this->atencion(), '35.00', $usuario->id_usuario);
        $url = '/pagos/paypal/'.$intento->id.'/'.$intento->token_acceso.'/retorno';
        $solicitudesAntes = Http::recorded()->count();

        $this->get($url.'?token=ORDENAJENA')->assertBadRequest();
        $this->assertSame($solicitudesAntes, Http::recorded()->count());
        $this->assertDatabaseCount('pagos', 0);
        $response = $this->get($url.'?token=5O190127TN364715T');

        $response->assertOk();
        $this->assertFalse($response->headers->has('Set-Cookie'));
        $this->assertDatabaseCount('pagos', 1);
        $this->assertDatabaseHas('pagos_paypal', ['id' => $intento->id, 'estado' => 'COMPLETADO']);
    }

    public function test_error_al_crear_orden_se_recupera_con_el_mismo_intento_y_clave_idempotente(): void
    {
        $peticiones = [];
        Http::fake(function (ClientRequest $request) use (&$peticiones) {
            if (str_ends_with($request->url(), '/v1/oauth2/token')) {
                return Http::response(['access_token' => 'token-ficticio']);
            }
            if ($request->url() === self::API.'/v2/checkout/orders') {
                $peticiones[] = $request->header('PayPal-Request-Id')[0];
                if (count($peticiones) === 1) {
                    return Http::response(['message' => 'Respuesta privada del proveedor'], 503);
                }

                return Http::response([
                    'id' => '5O190127TN364715T', 'status' => 'CREATED',
                    'links' => [['rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=5O190127TN364715T']],
                ], 201);
            }

            throw new \RuntimeException('Solicitud inesperada durante la recuperación.');
        });
        $usuario = Usuario::factory()->create();
        $service = app(PagoPayPalService::class);
        try {
            $service->crear($this->atencion(), '35.00', $usuario->id_usuario);
            $this->fail('El error del proveedor debe conservar un intento recuperable.');
        } catch (\RuntimeException $exception) {
            $this->assertStringNotContainsString('Respuesta privada', $exception->getMessage());
        }

        $intento = PagoPayPal::firstOrFail();
        $this->assertSame('CREADO', $intento->estado);
        $recuperado = $service->sincronizar($intento);

        $this->assertSame('PENDIENTE', $recuperado->estado);
        $this->assertSame([$intento->id, $intento->id], $peticiones);
        $this->assertDatabaseCount('pagos_paypal', 1);
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_recepcion_puede_abrir_formulario_y_estado_del_enlace(): void
    {
        $this->fakePayPal();
        $usuario = Usuario::factory()->create();
        $rol = Rol::factory()->create(['nombre' => 'RECEPCION', 'estado' => 'ACTIVO']);
        $usuario->roles()->attach($rol->id_rol);
        $atencion = $this->atencion();
        $intento = app(PagoPayPalService::class)->crear($atencion, '35.00', $usuario->id_usuario);

        $this->actingAs($usuario)->get('/caja/paypal?id_atencion='.$atencion->id_atencion)
            ->assertOk()->assertSee('Pago con PayPal')->assertSee('35.00');
        $this->actingAs($usuario)->get('/caja/paypal/'.$intento->id)
            ->assertOk()->assertSee('PayPal Sandbox')->assertSee('3.50');
    }

    public function test_rutas_de_caja_requieren_sesion_y_permiso(): void
    {
        Http::fake();
        $this->get('/caja/paypal')->assertRedirect(route('login'));
        $usuario = Usuario::factory()->create();
        $rol = Rol::factory()->create(['nombre' => 'VETERINARIO', 'estado' => 'ACTIVO']);
        $usuario->roles()->attach($rol->id_rol);

        $this->actingAs($usuario)->get('/caja/paypal')->assertForbidden();
        $this->actingAs($usuario)->post('/caja/paypal', [])->assertForbidden();
        $intento = PagoPayPal::create([
            'id' => (string) Str::uuid(), 'token_acceso' => Str::random(64),
            'id_usuario' => $usuario->id_usuario, 'id_atencion' => $this->atencion()->id_atencion,
            'monto_bob' => '35.00', 'monto_usd' => '3.50', 'tipo_cambio' => '10.000000', 'estado' => 'CREADO',
        ]);
        $this->actingAs($usuario)->get('/caja/paypal/'.$intento->id)->assertForbidden();
        $this->actingAs($usuario)->post('/caja/paypal/'.$intento->id.'/consultar')->assertForbidden();
        $this->actingAs($usuario)->post('/caja/paypal/'.$intento->id.'/enviar-correo')->assertForbidden();
        Http::assertNothingSent();
    }

    public function test_enlace_se_envia_solo_al_correo_registrado_del_propietario(): void
    {
        $this->fakePayPal();
        Mail::fake();
        $usuario = $this->recepcion();
        $atencion = $this->atencion();
        $persona = $atencion->paciente->propietario->persona;
        $persona->update(['email' => 'cliente@example.com']);
        $intento = app(PagoPayPalService::class)->crear($atencion, '35.00', $usuario->id_usuario);

        $this->actingAs($usuario)->post('/caja/paypal/'.$intento->id.'/enviar-correo', ['email' => 'otro@example.com'])
            ->assertSessionHasNoErrors()->assertSessionHas('paypal_mensaje');
        Mail::assertSent(EnlacePagoPayPal::class, fn ($mail) => $mail->hasTo('cliente@example.com')
            && ! $mail->hasTo('otro@example.com') && $mail->montoBob === '35.00');
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_no_envia_enlace_sin_correo_o_si_esta_completado(): void
    {
        $this->fakePayPal();
        Mail::fake();
        $usuario = $this->recepcion();
        $atencion = $this->atencion();
        $atencion->paciente->propietario->persona->update(['email' => null]);
        $intento = app(PagoPayPalService::class)->crear($atencion, '35.00', $usuario->id_usuario);
        $url = '/caja/paypal/'.$intento->id.'/enviar-correo';
        $this->actingAs($usuario)->post($url)->assertSessionHasErrors('correo');
        $intento->update(['estado' => 'COMPLETADO']);
        $this->post($url)->assertSessionHasErrors('correo');
        Mail::assertNothingSent();
    }

    public function test_paypal_rechaza_descuentos_y_caja_rechaza_tarjetas_manuales(): void
    {
        Http::fake();
        $usuario = $this->recepcion();
        $atencion = $this->atencion();
        $this->actingAs($usuario)->post('/caja/paypal', ['id_atencion' => $atencion->id_atencion, 'monto' => '30.00', 'descuento' => '5.00'])
            ->assertSessionHasErrors('descuento');
        foreach (['TARJETA_CREDITO', 'TARJETA_DEBITO'] as $nombre) {
            $metodo = MetodoPago::create(['nombre' => $nombre, 'estado' => 'ACTIVO']);
            $this->post('/caja/cobro', ['id_atencion' => $atencion->id_atencion, 'id_metodo_pago' => $metodo->id_metodo_pago, 'monto' => '35.00'])
                ->assertSessionHasErrors('id_metodo_pago');
        }
        $this->assertDatabaseCount('pagos', 0);
        Http::assertNothingSent();
    }

    public function test_formulario_de_caja_muestra_paypal_y_no_ofrece_tarjetas(): void
    {
        $usuario = $this->recepcion();
        MetodoPago::create(['nombre' => 'EFECTIVO', 'estado' => 'ACTIVO']);
        MetodoPago::create(['nombre' => 'TARJETA_CREDITO', 'estado' => 'ACTIVO']);
        MetodoPago::create(['nombre' => 'TARJETA_DEBITO', 'estado' => 'ACTIVO']);
        $this->actingAs($usuario)->get('/caja/cobro')->assertOk()
            ->assertSee('PayPal')->assertSee('Descuento aplicado (Bs)')
            ->assertDontSee('TARJETA_CREDITO')->assertDontSee('TARJETA_DEBITO')
            ->assertDontSee('Crear pago de prueba');
    }

    public function test_no_envia_enlace_modificado_fuera_de_paypal(): void
    {
        $this->fakePayPal();
        Mail::fake();
        $usuario = $this->recepcion();
        $atencion = $this->atencion();
        $atencion->paciente->propietario->persona->update(['email' => 'cliente@example.com']);
        $intento = app(PagoPayPalService::class)->crear($atencion, '35.00', $usuario->id_usuario);
        $intento->update(['approval_url' => 'https://example.com/falso']);
        $this->actingAs($usuario)->post('/caja/paypal/'.$intento->id.'/enviar-correo')->assertSessionHasErrors('correo');
        Mail::assertNothingSent();
    }

    public function test_caja_manual_no_puede_simular_un_paypal_confirmado(): void
    {
        Http::fake();
        $usuario = $this->recepcion();
        $metodo = MetodoPago::create(['nombre' => 'PAYPAL SANDBOX', 'estado' => 'ACTIVO']);

        $this->actingAs($usuario)->post('/caja/cobro', [
            'id_atencion' => $this->atencion()->id_atencion,
            'id_metodo_pago' => $metodo->id_metodo_pago,
            'monto' => '35.00',
        ])->assertSessionHasErrors('id_metodo_pago');

        $this->assertDatabaseCount('pagos', 0);
        Http::assertNothingSent();
    }

    public function test_no_se_anula_localmente_un_ingreso_confirmado_por_paypal(): void
    {
        $this->fakePayPal();
        $usuario = $this->recepcion();
        $service = app(PagoPayPalService::class);
        $intento = $service->crear($this->atencion(), '35.00', $usuario->id_usuario);
        $intento = $service->sincronizar($intento);

        $this->actingAs($usuario)->post('/caja/pagos/'.$intento->id_pago.'/anular', ['motivo' => 'Prueba de anulación local'])
            ->assertSessionHasErrors('error');

        $this->assertDatabaseHas('pagos', ['id_pago' => $intento->id_pago, 'estado' => 'COMPLETADO']);
        $this->assertDatabaseCount('devolucion_pagos', 0);
    }

    public function test_orden_voided_verificada_libera_la_atencion_para_otro_enlace(): void
    {
        $creaciones = 0;
        Http::fake(function (ClientRequest $request) use (&$creaciones) {
            if (str_ends_with($request->url(), '/v1/oauth2/token')) {
                return Http::response(['access_token' => 'token-ficticio']);
            }
            if ($request->url() === self::API.'/v2/checkout/orders' && $request->method() === 'POST') {
                $id = ++$creaciones === 1 ? '5O190127TN364715T' : '6O190127TN364715T';

                return Http::response(['id' => $id, 'links' => [[
                    'rel' => 'approve', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token='.$id,
                ]]], 201);
            }
            if ($request->url() === self::API.'/v2/checkout/orders/5O190127TN364715T') {
                $order = $this->orden(PagoPayPal::firstOrFail(), false, null, 'COMPLETED');
                $order['status'] = 'VOIDED';

                return Http::response($order);
            }

            throw new \RuntimeException('No debe capturarse una orden anulada en PayPal.');
        });
        $usuario = Usuario::factory()->create();
        $atencion = $this->atencion();
        $service = app(PagoPayPalService::class);
        $primero = $service->crear($atencion, '35.00', $usuario->id_usuario);
        $service->sincronizar($primero);
        $segundo = $service->crear($atencion, '35.00', $usuario->id_usuario);

        $this->assertSame('DENEGADO', $primero->fresh()->estado);
        $this->assertSame('PENDIENTE', $segundo->estado);
        $this->assertNotSame($primero->id, $segundo->id);
        $this->assertDatabaseCount('pagos_paypal', 2);
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_error_de_consulta_se_muestra_en_pantalla_sin_exponer_respuesta_remota(): void
    {
        $this->fakePayPal('error_http');
        $usuario = $this->recepcion();
        $intento = app(PagoPayPalService::class)->crear($this->atencion(), '35.00', $usuario->id_usuario);
        $url = '/caja/paypal/'.$intento->id;

        $this->actingAs($usuario)->from($url)->post($url.'/consultar')->assertRedirect($url)->assertSessionHasErrors('paypal');
        $this->get($url)->assertOk()->assertDontSee('ERROR-PRIVADO-PROVEEDOR')->assertSee('Consulta el estado');
        $this->assertDatabaseCount('pagos', 0);
    }

    public function test_cancelacion_publica_no_revierte_cobro_confirmado_ni_revela_datos_clinicos(): void
    {
        $this->fakePayPal();
        $usuario = Usuario::factory()->create();
        $atencion = $this->atencion();
        $service = app(PagoPayPalService::class);
        $intento = $service->crear($atencion, '35.00', $usuario->id_usuario, 'OBSERVACION-PRIVADA-PRUEBA');
        $service->sincronizar($intento);

        $response = $this->get('/pagos/paypal/'.$intento->id.'/'.$intento->token_acceso.'/cancelado');

        $response->assertOk();
        $response->assertDontSee('OBSERVACION-PRIVADA-PRUEBA');
        $response->assertDontSee($atencion->paciente->nombre);
        $this->assertFalse($response->headers->has('Set-Cookie'));
        $this->assertDatabaseHas('pagos_paypal', ['id' => $intento->id, 'estado' => 'COMPLETADO']);
        $this->assertDatabaseCount('pagos', 1);
        $this->get('/pagos/paypal/'.$intento->id.'/'.str_repeat('x', 64).'/cancelado')->assertNotFound();
    }

    private function atencion(): Atencion
    {
        return Atencion::factory()->create(['id_cita' => null, 'total_final' => '100.00', 'estado' => 'FINALIZADA']);
    }

    private function recepcion(): Usuario
    {
        $usuario = Usuario::factory()->create();
        $rol = Rol::firstOrCreate(['nombre' => 'RECEPCION'], ['estado' => 'ACTIVO']);
        $usuario->roles()->attach($rol->id_rol);

        return $usuario;
    }

    private function fakePayPal(?string $alteracion = null, string $estadoCaptura = 'COMPLETED'): void
    {
        $capturada = false;
        Http::fake(function (ClientRequest $request) use (&$capturada, $alteracion, $estadoCaptura) {
            if ($request->url() === self::API.'/v1/oauth2/token') {
                return Http::response(['access_token' => 'token-ficticio', 'expires_in' => 300]);
            }
            if ($request->url() === self::API.'/v2/checkout/orders' && $request->method() === 'POST') {
                return Http::response([
                    'id' => '5O190127TN364715T', 'status' => 'CREATED',
                    'links' => [['rel' => 'payer-action', 'href' => 'https://www.sandbox.paypal.com/checkoutnow?token=5O190127TN364715T']],
                ], 201);
            }
            if ($request->url() === self::API.'/v2/checkout/orders/5O190127TN364715T/capture') {
                $capturada = true;

                return Http::response($this->orden(PagoPayPal::firstOrFail(), true, null, $estadoCaptura), 201);
            }
            if ($request->url() === self::API.'/v2/checkout/orders/5O190127TN364715T' && $request->method() === 'GET') {
                if ($alteracion === 'error_http') {
                    return Http::response(['message' => 'ERROR-PRIVADO-PROVEEDOR'], 503);
                }

                return Http::response($this->orden(PagoPayPal::firstOrFail(), $capturada, $alteracion, $estadoCaptura));
            }
            if ($request->url() === self::API.'/v1/notifications/verify-webhook-signature') {
                return Http::response(['verification_status' => 'SUCCESS']);
            }

            throw new \RuntimeException('Solicitud de prueba inesperada: '.$request->method().' '.$request->url());
        });
    }

    private function orden(PagoPayPal $intento, bool $capturada, ?string $alteracion, string $estadoCaptura): array
    {
        $unit = [
            'reference_id' => $intento->id,
            'custom_id' => $intento->id,
            'amount' => ['currency_code' => 'USD', 'value' => $intento->monto_usd],
            'payee' => ['merchant_id' => 'SELLER-TEST'],
        ];
        if ($capturada) {
            $unit['payments']['captures'] = [[
                'id' => '3C679366HH908993F',
                'status' => $estadoCaptura,
                'amount' => ['currency_code' => 'USD', 'value' => $intento->monto_usd],
                'final_capture' => true,
            ]];
        }
        switch ($alteracion) {
            case 'monto': $unit['amount']['value'] = '99.00';
                break;
            case 'moneda': $unit['amount']['currency_code'] = 'EUR';
                break;
            case 'custom_id': $unit['custom_id'] = 'otro-intento';
                break;
            case 'reference_id': $unit['reference_id'] = 'otro-intento';
                break;
        }
        if ($capturada) {
            switch ($alteracion) {
                case 'capture_monto': $unit['payments']['captures'][0]['amount']['value'] = '99.00';
                    break;
                case 'capture_moneda': $unit['payments']['captures'][0]['amount']['currency_code'] = 'EUR';
                    break;
                case 'capture_final': $unit['payments']['captures'][0]['final_capture'] = false;
                    break;
                case 'payee_cambio': $unit['payee']['merchant_id'] = 'OTROCOMERCIO';
                    break;
            }
        }

        return [
            'id' => $alteracion === 'order_id' ? 'ORDER-AJENA' : '5O190127TN364715T',
            'intent' => 'CAPTURE',
            'status' => $capturada ? 'COMPLETED' : 'APPROVED',
            'purchase_units' => [$unit],
        ];
    }

    private function evento(): array
    {
        return [
            'id' => 'EVENT-TEST-1',
            'event_type' => 'PAYMENT.CAPTURE.COMPLETED',
            'resource' => [
                'id' => '3C679366HH908993F',
                'supplementary_data' => ['related_ids' => ['order_id' => '5O190127TN364715T']],
            ],
        ];
    }

    private function webhookHeaders(): array
    {
        return [
            'PAYPAL-AUTH-ALGO' => 'SHA256withRSA',
            'PAYPAL-CERT-URL' => 'https://api.sandbox.paypal.com/v1/notifications/certs/CERT-TEST',
            'PAYPAL-TRANSMISSION-ID' => 'TRANSMISSION-TEST',
            'PAYPAL-TRANSMISSION-SIG' => 'signature-ficticia',
            'PAYPAL-TRANSMISSION-TIME' => '2026-11-01T12:00:00Z',
        ];
    }
}
