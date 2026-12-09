<?php

namespace App\Modulos\Integraciones\Services;

use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\Integraciones\Models\VerificacionN8n;
use Illuminate\Support\Facades\DB;

class VerificacionPropietario
{
    public function __construct(private LimitarVerificacion $limitar, private CorreoOtpN8n $correoOtp) {}

    public function solicitar(string $documento, string $canal): void
    {
        $codigo = $this->correoOtp->generar();

        $correo = DB::transaction(function () use ($documento, $canal, $codigo): ?string {
            if (! $this->limitar->consumir('solicitar', [
                'documento:'.$documento => 5,
                'canal:'.$canal => 10,
            ], config('services.n8n.otp_resend_seconds'))) {
                return null;
            }

            $persona = $this->buscarPropietario($documento);
            if (! $persona || ! filter_var($persona->email, FILTER_VALIDATE_EMAIL)
                || ! $this->correoOtp->destinatarioPermitido($persona->email) || ! $this->correoOtp->disponible()) {
                return null;
            }

            $verificacion = VerificacionN8n::query()->lockForUpdate()->firstOrNew([
                'id_propietario' => $persona->getKey(),
                'canal_id' => $canal,
            ]);
            $verificacion->fill([
                'codigo_hash' => $this->hashCodigo($codigo, $persona->getKey(), $canal),
                'intentos' => 0,
                'expira_en' => now()->addMinutes(config('services.n8n.otp_expiration')),
                'verificado_en' => null,
            ])->save();

            return $persona->email;
        }, 3);

        if ($correo !== null) {
            $this->correoOtp->enviar($correo, $codigo);
        }
    }

    /**
     * @return array{token_sesion: string, expira_en: string}|null
     */
    public function confirmar(string $documento, string $canal, string $codigo): ?array
    {
        return DB::transaction(function () use ($documento, $canal, $codigo): ?array {
            if (! $this->limitar->consumir('confirmar', [
                'documento:'.$documento => 15,
                'canal:'.$canal => 30,
            ])) {
                return null;
            }

            $persona = $this->buscarPropietario($documento);
            if (! $persona || ! $this->correoOtp->destinatarioPermitido($persona->email)) {
                return null;
            }

            $verificacion = VerificacionN8n::query()
                ->where('id_propietario', $persona->getKey())
                ->where('canal_id', $canal)
                ->lockForUpdate()
                ->first();

            if (! $verificacion || $verificacion->verificado_en || ! $verificacion->expira_en->isFuture()
                || $verificacion->intentos >= config('services.n8n.otp_max_attempts')) {
                return null;
            }

            if (! hash_equals($verificacion->codigo_hash, $this->hashCodigo($codigo, $verificacion->id_propietario, $canal))) {
                $verificacion->increment('intentos');

                return null;
            }

            $token = bin2hex(random_bytes(32));
            $expira = now()->addMinutes(config('services.n8n.session_expiration'));
            $verificacion->update([
                'verificado_en' => now(),
                'sesion_hash' => hash('sha256', $token),
                'sesion_expira_en' => $expira,
            ]);

            if (str_starts_with($canal, 'telegram:')) {
                $chat = ConversacionRecepcionN8n::admiteCanal($canal);
                $eventos = config('services.n8n.eventos_cita_activos');
                if ($chat || $eventos) {
                    VerificacionN8n::where('canal_id', $canal)->where('id_propietario', '!=', $verificacion->id_propietario)
                        ->whereNotNull('sesion_hash')->update(['sesion_hash' => null, 'sesion_expira_en' => null]);
                }
                if ($chat) {
                    app(ConversacionRecepcionN8n::class)->vincular($canal, $verificacion->id_propietario);
                }
                if ($eventos) {
                    app(EventosCitaN8n::class)->invalidarVinculoAnterior($verificacion->id_propietario, $canal);
                }
            }

            return ['token_sesion' => $token, 'expira_en' => $expira->toIso8601String()];
        }, 3);
    }

    private function buscarPropietario(string $documento): ?Persona
    {
        $personas = Persona::query()->where('documento', $documento)->has('propietario')->limit(2)->lockForUpdate()->get();

        return $personas->count() === 1 ? $personas->first() : null;
    }

    private function hashCodigo(string $codigo, int $propietario, string $canal): string
    {
        return hash_hmac('sha256', json_encode([$propietario, $canal, $codigo], JSON_THROW_ON_ERROR), config('app.key'));
    }
}
