<?php

namespace App\Modulos\AdministracionSeguridad\Services;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\URL;
use Illuminate\Support\Str;

class ActivarCuentaCliente
{
    public function enviar(Usuario $usuario): bool
    {
        $email = $usuario->correoDeSeguridad();
        if (! $usuario->esCliente() || $usuario->estado !== Usuario::PENDIENTE_ACTIVACION || ! $this->puedeEnviar($email)) {
            return false;
        }

        $token = Str::random(64);
        $vence = now()->addHours(24);
        $emitido = Usuario::whereKey($usuario->getKey())
            ->where('estado', Usuario::PENDIENTE_ACTIVACION)
            ->update([
                'email_verification_token' => hash('sha256', $token),
                'email_verification_expires_at' => $vence,
            ]);
        if (! $emitido) {
            return false;
        }
        $url = URL::temporarySignedRoute('activacion.cliente', $vence, ['usuario' => $usuario->getKey(), 'token' => $token]);
        try {
            Mail::raw("Activa tu cuenta de cliente de Petdiatría.\nUsuario: {$usuario->nombre_usuario}\n\n"
                ."Abre este enlace para establecer tu contraseña. Caduca en 24 horas.\n{$url}\n\n"
                .'Si no solicitaste esta cuenta, puedes ignorar este mensaje.',
                fn ($correo) => $correo->to($email)->subject('Activa tu cuenta de cliente de Petdiatría'));

            return true;
        } catch (\Throwable $e) {
            // La excepción del proveedor puede incluir datos del mensaje o de su destinatario.
            logger()->warning('Falló el envío de activación de una cuenta de cliente.', ['id_usuario' => $usuario->getKey()]);

            return false;
        }
    }

    public function enlaceValido(Usuario $usuario, string $token): bool
    {
        return $usuario->esCliente() && $usuario->estado === Usuario::PENDIENTE_ACTIVACION
            && ! $usuario->hasVerifiedEmail()
            && $usuario->email_verification_expires_at?->isFuture()
            && hash_equals((string) $usuario->email_verification_token, hash('sha256', $token));
    }

    public function completar(Usuario $usuario, string $token, string $password): void
    {
        DB::transaction(function () use ($usuario, $token, $password): void {
            $actual = Usuario::whereKey($usuario->getKey())->lockForUpdate()->firstOrFail();
            abort_unless($this->enlaceValido($actual, $token), 403, 'El enlace de activación no está disponible.');
            $actual->update([
                'password_hash' => Hash::make($password),
                'estado' => 'ACTIVO',
                'email_verified_at' => now(),
                'email_verification_token' => null,
                'email_verification_expires_at' => null,
            ]);
            AuditService::log('ACTIVAR_CUENTA_CLIENTE', 'AUTENTICACION', [], $actual, $actual->getKey());
        });
    }

    private function puedeEnviar(?string $email): bool
    {
        if (! filter_var($email, FILTER_VALIDATE_EMAIL)) {
            return false;
        }

        if (config('mail.default') === 'resend' && str_ends_with(strtolower((string) config('mail.from.address')), '@resend.dev')) {
            $permitido = trim((string) config('services.n8n.otp_allowed_email'));

            return $permitido !== '' && strcasecmp($email, $permitido) === 0;
        }

        return true;
    }
}
