<?php

namespace App\Modulos\CajaPagos\Services;

use App\Modulos\CajaPagos\Models\PagoPayPal;
use Illuminate\Http\Client\ConnectionException;
use Illuminate\Http\Client\PendingRequest;
use Illuminate\Support\Facades\Http;
use RuntimeException;

class PayPalClient
{
    private const API_BASE = 'https://api-m.sandbox.paypal.com';

    public function isConfigured(): bool
    {
        $rate = config('paypal.bob_per_usd');

        return filter_var(config('paypal.enabled', false), FILTER_VALIDATE_BOOLEAN)
            && is_string(config('paypal.client_id'))
            && trim(config('paypal.client_id')) !== ''
            && is_string(config('paypal.secret'))
            && trim(config('paypal.secret')) !== ''
            && (is_string($rate) || is_int($rate) || is_float($rate))
            && preg_match('/^\d{1,8}(?:\.\d{1,6})?$/D', (string) $rate) === 1
            && (float) $rate > 0
            && (float) $rate <= 1000000;
    }

    public function createOrder(PagoPayPal $intento, string $returnUrl, string $cancelUrl): array
    {
        $amount = number_format((float) $intento->monto_usd, 2, '.', '');
        if ((float) $amount <= 0 || ! filter_var($returnUrl, FILTER_VALIDATE_URL) || ! filter_var($cancelUrl, FILTER_VALIDATE_URL)) {
            throw new RuntimeException('No se pudo preparar el pago de prueba.');
        }

        // Solo se envía una referencia aleatoria; no salen datos clínicos ni personales.
        return $this->request('POST', '/v2/checkout/orders', [
            'intent' => 'CAPTURE',
            'purchase_units' => [[
                'reference_id' => (string) $intento->id,
                'custom_id' => (string) $intento->id,
                'amount' => [
                    'currency_code' => 'USD',
                    'value' => $amount,
                ],
            ]],
            'payment_source' => [
                'paypal' => [
                    'experience_context' => [
                        'user_action' => 'PAY_NOW',
                        'shipping_preference' => 'NO_SHIPPING',
                        'return_url' => $returnUrl,
                        'cancel_url' => $cancelUrl,
                    ],
                ],
            ],
        ], (string) $intento->id);
    }

    public function getOrder(string $orderId): array
    {
        return $this->request('GET', '/v2/checkout/orders/'.$this->orderId($orderId));
    }

    public function captureOrder(string $orderId, string $requestId): array
    {
        return $this->request('POST', '/v2/checkout/orders/'.$this->orderId($orderId).'/capture', [], $requestId);
    }

    public function approvalUrl(array $order): string
    {
        foreach (($order['links'] ?? []) as $link) {
            if (! is_array($link) || ! in_array($link['rel'] ?? null, ['payer-action', 'approve'], true)) {
                continue;
            }

            $url = $link['href'] ?? null;
            if (! is_string($url) || ! filter_var($url, FILTER_VALIDATE_URL)) {
                continue;
            }

            $parts = parse_url($url);
            if (($parts['scheme'] ?? '') === 'https'
                && in_array(strtolower($parts['host'] ?? ''), ['www.sandbox.paypal.com', 'sandbox.paypal.com'], true)
                && ! isset($parts['user'])
                && ! isset($parts['pass'])
                && (! isset($parts['port']) || $parts['port'] === 443)) {
                return $url;
            }
        }

        throw new RuntimeException('PayPal no devolvió un enlace válido de pago de prueba.');
    }

    public function verifyWebhook(array $event, array $headers): bool
    {
        $webhookId = config('paypal.webhook_id');
        if (! $this->isConfigured() || ! is_string($webhookId) || trim($webhookId) === '' || empty($event['id'])) {
            return false;
        }

        $normalized = [];
        foreach ($headers as $name => $value) {
            $normalized[strtolower((string) $name)] = is_array($value) ? ($value[0] ?? null) : $value;
        }

        $payload = ['webhook_id' => $webhookId, 'webhook_event' => $event];
        foreach ([
            'auth_algo' => 'paypal-auth-algo',
            'cert_url' => 'paypal-cert-url',
            'transmission_id' => 'paypal-transmission-id',
            'transmission_sig' => 'paypal-transmission-sig',
            'transmission_time' => 'paypal-transmission-time',
        ] as $field => $header) {
            $value = $normalized[$header] ?? null;
            if (! is_string($value) || trim($value) === '' || strlen($value) > 4096) {
                return false;
            }
            $payload[$field] = $value;
        }

        $cert = parse_url($payload['cert_url']);
        if (($cert['scheme'] ?? '') !== 'https'
            || ! in_array(strtolower($cert['host'] ?? ''), ['api.sandbox.paypal.com', 'api-m.sandbox.paypal.com'], true)
            || isset($cert['user']) || isset($cert['pass'])
            || (isset($cert['port']) && $cert['port'] !== 443)
            || ! str_starts_with($cert['path'] ?? '', '/v1/notifications/certs/')) {
            return false;
        }

        $response = $this->request('POST', '/v1/notifications/verify-webhook-signature', $payload);

        return ($response['verification_status'] ?? null) === 'SUCCESS';
    }

    private function orderId(string $orderId): string
    {
        if (! preg_match('/^[A-Za-z0-9]{1,64}$/D', $orderId)) {
            throw new RuntimeException('La referencia de PayPal no es válida.');
        }

        return $orderId;
    }

    private function accessToken(): string
    {
        if (! $this->isConfigured()) {
            throw new RuntimeException('PayPal Sandbox todavía no está configurado.');
        }

        try {
            $response = Http::acceptJson()
                ->asForm()
                ->withBasicAuth(config('paypal.client_id'), config('paypal.secret'))
                ->connectTimeout(5)
                ->timeout(15)
                ->withOptions($this->httpOptions())
                ->post(self::API_BASE.'/v1/oauth2/token', ['grant_type' => 'client_credentials']);
        } catch (ConnectionException) {
            throw new RuntimeException('No se pudo conectar con PayPal Sandbox. Intenta nuevamente.');
        }

        $token = $response->json('access_token');
        if (! $response->successful() || ! is_string($token) || $token === '') {
            throw new RuntimeException('No se pudo autenticar la aplicación en PayPal Sandbox.');
        }

        return $token;
    }

    private function authenticatedRequest(): PendingRequest
    {
        return Http::acceptJson()
            ->asJson()
            ->withToken($this->accessToken())
            ->connectTimeout(5)
            ->timeout(20)
            ->withOptions($this->httpOptions());
    }

    private function httpOptions(): array
    {
        $options = ['allow_redirects' => false];

        // Windows PHP builds using OpenSSL may lack a CA bundle.
        if (PHP_OS_FAMILY === 'Windows' && defined('CURLSSLOPT_NATIVE_CA')) {
            $options['curl'] = [CURLOPT_SSL_OPTIONS => CURLSSLOPT_NATIVE_CA];
        }

        return $options;
    }

    private function request(string $method, string $path, array $payload = [], ?string $requestId = null): array
    {
        $request = $this->authenticatedRequest();
        if ($requestId !== null) {
            if (! preg_match('/^[A-Za-z0-9_-]{1,108}$/D', $requestId)) {
                throw new RuntimeException('La referencia del intento de pago no es válida.');
            }
            $request = $request->withHeaders(['PayPal-Request-Id' => $requestId, 'Prefer' => 'return=representation']);
        }

        try {
            $response = $method === 'GET'
                ? $request->get(self::API_BASE.$path)
                : $request->withBody($payload === [] ? '{}' : json_encode($payload, JSON_THROW_ON_ERROR), 'application/json')->post(self::API_BASE.$path);
        } catch (ConnectionException) {
            throw new RuntimeException('No se pudo confirmar la respuesta de PayPal Sandbox. Consulta el estado antes de reintentar.');
        }

        $data = $response->json();
        if (! $response->successful() || ! is_array($data)) {
            throw new RuntimeException('PayPal Sandbox no pudo completar la operación. Consulta el estado antes de reintentar.');
        }

        return $data;
    }
}
