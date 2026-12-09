<?php

namespace App\Modulos\Integraciones\Services;

use Illuminate\Support\Facades\Log;
use Illuminate\Support\Facades\Mail;
use Throwable;

use function Illuminate\Support\defer;

class CorreoOtpN8n
{
    public function generar(): string
    {
        return str_pad((string) random_int(0, 999999), 6, '0', STR_PAD_LEFT);
    }

    public function hash(string $codigo, array $contexto): string
    {
        return hash_hmac('sha256', json_encode([$contexto, $codigo], JSON_THROW_ON_ERROR), config('app.key'));
    }

    public function disponible(): bool
    {
        return $this->transporte() !== null;
    }

    public function destinatarioPermitido(string $correo): bool
    {
        if (! config('services.n8n.otp_recipient_restriction_enabled')) {
            return true;
        }

        $permitido = config('services.n8n.otp_allowed_email');
        if (! is_string($permitido) || trim($permitido) === '') {
            return false;
        }

        return hash_equals(mb_strtolower(trim($permitido)), mb_strtolower(trim($correo)));
    }

    public function enviar(string $correo, string $codigo): void
    {
        defer(function () use ($correo, $codigo): void {
            $mailer = $this->transporte();
            if ($mailer === null || ! $this->destinatarioPermitido($correo)) {
                return;
            }

            try {
                $minutos = config('services.n8n.otp_expiration');
                Mail::mailer($mailer)->raw(
                    "Tu código de verificación de Petdiatría es {$codigo}. Vence en {$minutos} minutos.",
                    fn ($mensaje) => $mensaje->to($correo)->subject('Verificación de Petdiatría'),
                );
            } catch (Throwable) {
                Log::warning('No se pudo entregar un código de verificación de n8n.');
            }
        });
    }

    private function transporte(): ?string
    {
        if (app()->environment('local', 'testing')) {
            return app()->environment('testing') ? 'array' : 'log';
        }

        $mailer = config('mail.default');
        $transport = config("mail.mailers.{$mailer}.transport");

        return config('services.n8n.otp_email_enabled') && in_array($transport, ['smtp', 'ses', 'postmark', 'mailgun', 'resend'], true)
            ? $mailer
            : null;
    }
}
