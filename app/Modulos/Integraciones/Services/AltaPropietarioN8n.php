<?php

namespace App\Modulos\Integraciones\Services;

use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\ClientesMascotas\Services\RegistrarPropietario;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

class AltaPropietarioN8n
{
    public function __construct(
        private LimitarVerificacion $limitar,
        private CorreoOtpN8n $otp,
        private RegistrarPropietario $registrar,
    ) {}

    public function solicitar(string $canal, array $datos): void
    {
        $codigo = $this->otp->generar();
        $enviar = DB::transaction(function () use ($canal, $datos, $codigo): bool {
            if (! $this->limitar->consumir('solicitar', [
                'documento:'.$datos['documento'] => 5,
                'canal:'.$canal => 10,
                'correo:'.mb_strtolower($datos['email']) => 5,
            ], config('services.n8n.otp_resend_seconds'))) {
                return false;
            }

            $clave = $this->clave($canal, $datos['documento']);
            DB::table('n8n_altas_propietario')->where('clave', $clave)->lockForUpdate()->first();

            if (! $this->otp->destinatarioPermitido($datos['email']) || ! $this->otp->disponible()
                || Persona::where('documento', $datos['documento'])->exists()) {
                return false;
            }

            DB::table('n8n_altas_propietario')->upsert([[
                'clave' => $clave,
                'codigo_hash' => $this->otp->hash($codigo, [$clave, $datos]),
                'intentos' => 0,
                'expira_en' => now()->addMinutes(config('services.n8n.otp_expiration')),
                'consumido_en' => null,
            ]], ['clave'], ['codigo_hash', 'intentos', 'expira_en', 'consumido_en']);

            return true;
        }, 3);

        if ($enviar) {
            $this->otp->enviar($datos['email'], $codigo);
        }
    }

    public function confirmar(string $canal, array $datos, string $codigo): bool
    {
        try {
            return DB::transaction(function () use ($canal, $datos, $codigo): bool {
                if (! $this->limitar->consumir('confirmar', [
                    'documento:'.$datos['documento'] => 15,
                    'canal:'.$canal => 30,
                ])) {
                    return false;
                }

                if (! $this->otp->destinatarioPermitido($datos['email'])) {
                    return false;
                }

                $clave = $this->clave($canal, $datos['documento']);
                $consulta = DB::table('n8n_altas_propietario')->where('clave', $clave);
                $alta = $consulta->lockForUpdate()->first();

                if (! $alta || $alta->consumido_en || ! now()->lt($alta->expira_en)
                    || $alta->intentos >= config('services.n8n.otp_max_attempts')) {
                    return false;
                }

                if (! hash_equals($alta->codigo_hash, $this->otp->hash($codigo, [$clave, $datos]))) {
                    $consulta->increment('intentos');

                    return false;
                }

                if (Persona::where('documento', $datos['documento'])->exists()) {
                    return false;
                }

                $this->registrar->ejecutar($datos);
                $consulta->update(['consumido_en' => now()]);

                return true;
            }, 3);
        } catch (ValidationException $exception) {
            if (isset($exception->errors()['documento'])) {
                return false;
            }

            throw $exception;
        }
    }

    private function clave(string $canal, string $documento): string
    {
        return hash_hmac('sha256', 'alta:'.json_encode([$canal, $documento], JSON_THROW_ON_ERROR), config('app.key'));
    }
}
