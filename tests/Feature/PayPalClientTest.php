<?php

namespace Tests\Feature;

use App\Modulos\CajaPagos\Services\PayPalClient;
use Illuminate\Http\Client\Request;
use Illuminate\Support\Facades\Http;
use PHPUnit\Framework\Attributes\DataProvider;
use RuntimeException;
use Tests\TestCase;

class PayPalClientTest extends TestCase
{
    protected function setUp(): void
    {
        parent::setUp();
        config([
            'paypal.enabled' => true,
            'paypal.client_id' => 'test-client',
            'paypal.secret' => 'test-secret',
            'paypal.webhook_id' => 'test-webhook',
            'paypal.bob_per_usd' => '10.000000',
        ]);
        Http::preventStrayRequests();
    }

    #[DataProvider('enlacesNoPermitidos')]
    public function test_no_redirige_a_hosts_ajenos_ni_a_checkout_live(string $url): void
    {
        $this->expectException(RuntimeException::class);
        app(PayPalClient::class)->approvalUrl(['links' => [['rel' => 'payer-action', 'href' => $url]]]);
    }

    public static function enlacesNoPermitidos(): array
    {
        return [
            ['http://www.sandbox.paypal.com/checkoutnow'],
            ['https://www.paypal.com/checkoutnow'],
            ['https://www.sandbox.paypal.com.ejemplo.invalid/checkoutnow'],
            ['https://www.sandbox.paypal.com@ejemplo.invalid/checkoutnow'],
            ['https://usuario@www.sandbox.paypal.com/checkoutnow'],
            ['https://www.sandbox.paypal.com:8443/checkoutnow'],
        ];
    }

    public function test_webhook_incompleto_se_rechaza_antes_de_acceder_a_la_red(): void
    {
        Http::fake();

        $this->assertFalse(app(PayPalClient::class)->verifyWebhook(['id' => 'EVENTTEST'], []));
        Http::assertNothingSent();
    }

    public function test_verifica_firma_con_paypal_usando_id_de_webhook_configurado(): void
    {
        Http::fake([
            'https://api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'test-token']),
            'https://api-m.sandbox.paypal.com/v1/notifications/verify-webhook-signature' => Http::response(['verification_status' => 'SUCCESS']),
        ]);
        $event = ['id' => 'EVENTTEST', 'event_type' => 'PAYMENT.CAPTURE.COMPLETED'];
        $headers = [
            'PayPal-Auth-Algo' => ['SHA256withRSA'],
            'PayPal-Cert-Url' => ['https://api.sandbox.paypal.com/v1/notifications/certs/TESTCERT'],
            'PayPal-Transmission-Id' => ['TRANSMISSIONTEST'],
            'PayPal-Transmission-Sig' => ['test-signature'],
            'PayPal-Transmission-Time' => ['2026-11-01T12:00:00Z'],
        ];

        $this->assertTrue(app(PayPalClient::class)->verifyWebhook($event, $headers));
        Http::assertSent(function (Request $request) use ($event): bool {
            return str_ends_with($request->url(), '/verify-webhook-signature')
                && $request['webhook_id'] === 'test-webhook'
                && $request['webhook_event'] === $event
                && $request['transmission_sig'] === 'test-signature';
        });
    }

    public function test_error_remoto_no_expone_respuesta_ni_credenciales(): void
    {
        Http::fake([
            'https://api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'test-token']),
            'https://api-m.sandbox.paypal.com/v2/checkout/orders/TESTORDER' => Http::response(['error_description' => 'CUERPO-PRIVADO test-secret test-token'], 503),
        ]);

        try {
            app(PayPalClient::class)->getOrder('TESTORDER');
            $this->fail('La indisponibilidad de PayPal debe comunicarse sin datos privados.');
        } catch (RuntimeException $exception) {
            $this->assertStringNotContainsString('CUERPO-PRIVADO', $exception->getMessage());
            $this->assertStringNotContainsString('test-secret', $exception->getMessage());
            $this->assertStringNotContainsString('test-token', $exception->getMessage());
        }
    }

    public function test_captura_tiene_clave_idempotente_y_usa_exclusivamente_sandbox(): void
    {
        Http::fake([
            'https://api-m.sandbox.paypal.com/v1/oauth2/token' => Http::response(['access_token' => 'test-token']),
            'https://api-m.sandbox.paypal.com/v2/checkout/orders/TESTORDER/capture' => Http::response(['id' => 'TESTORDER', 'status' => 'COMPLETED']),
        ]);

        app(PayPalClient::class)->captureOrder('TESTORDER', 'capture-uuid-test');

        Http::assertSent(fn (Request $request) => $request->url() === 'https://api-m.sandbox.paypal.com/v2/checkout/orders/TESTORDER/capture'
            && $request->hasHeader('PayPal-Request-Id', 'capture-uuid-test')
            && $request->body() === '{}');
        Http::assertNotSent(fn (Request $request) => ! str_starts_with($request->url(), 'https://api-m.sandbox.paypal.com/'));
    }
}
