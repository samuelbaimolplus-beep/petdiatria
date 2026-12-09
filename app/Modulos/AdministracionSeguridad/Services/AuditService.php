<?php

namespace App\Modulos\AdministracionSeguridad\Services;

use App\Modulos\AdministracionSeguridad\Models\AuditoriaLog;
use Illuminate\Database\Eloquent\Model;
use Illuminate\Support\Facades\Auth;
use Illuminate\Support\Facades\Log;

class AuditService
{
    /**
     * Registra un evento en la bitácora inmutable de auditoría.
     *
     * @param  string  $accion  Ej: LOGIN, ANULAR_COBRO, CAMBIO_PRECIO, CANCELAR_CITA, CAMBIO_ROL
     * @param  string  $modulo  Ej: CAJA, CITAS, HISTORIAL, USUARIOS, INVENTARIO, CIRUGIAS
     * @param  array<string, mixed>  $detalles  Datos adicionales relevantes
     * @param  Model|null  $entidad  Modelo afectado
     * @param  int|null  $idUsuario  ID del usuario (opcional, defaults a Auth::id())
     */
    public static function log(
        string $accion,
        string $modulo,
        array $detalles = [],
        Model|string|int|null $entidad = null,
        ?int $idUsuario = null,
        string $resultado = 'EXITO',
        ?string $descripcion = null
    ): ?AuditoriaLog {
        try {
            $user = Auth::user();
            $userId = $idUsuario ?? $user?->getAuthIdentifier();
            if ($user && $userId === $user->getAuthIdentifier() && PermisosSistema::enSimulacion($user)) {
                $detalles['rol_efectivo'] = $user->rol_principal;
            }

            $desc = $descripcion ?? ($detalles['descripcion'] ?? "Operación {$accion} ejecutada en el módulo {$modulo}");

            $entidadTipo = ($entidad instanceof Model) ? get_class($entidad) : null;
            $entidadId = ($entidad instanceof Model)
                ? (string) $entidad->getKey()
                : ($entidad !== null ? (string) $entidad : ($detalles['id_registro'] ?? null));

            return AuditoriaLog::create([
                'id_usuario' => $userId,
                'accion' => strtoupper($accion),
                'modulo' => strtoupper($modulo),
                'entidad_tipo' => $entidadTipo,
                'entidad_id' => $entidadId,
                'resultado' => strtoupper($resultado),
                'descripcion' => substr((string) $desc, 0, 500),
                'ip_address' => request()->ip() ?? '127.0.0.1',
                'user_agent' => substr((string) request()->userAgent(), 0, 500),
                'detalles' => self::sanitize($detalles),
                'created_at' => now(),
            ]);
        } catch (\Throwable $e) {
            // Un fallo en auditoría nunca debe romper la transacción principal
            Log::error('Error registrando auditoría: '.$e->getMessage(), [
                'accion' => $accion,
                'modulo' => $modulo,
            ]);

            return null;
        }
    }

    /**
     * Sanitiza recursivamente el arreglo de detalles para evitar que credenciales,
     * tokens u OTPs se almacenen en texto claro en la bitácora (SEC-23).
     *
     * @param  array<string, mixed>  $data
     * @return array<string, mixed>
     */
    public static function sanitize(array $data): array
    {
        $sensitiveKeys = [
            'password',
            'password_confirmation',
            'password_hash',
            'token',
            'two_factor_secret',
            'recovery_codes',
            'two_factor_recovery_codes',
            'otp',
            'codigo_otp',
            'secret',
            'api_token',
            'remember_token',
            'pin',
            'cvv',
            'tarjeta',
            'numero_tarjeta',
            'credit_card',
        ];

        foreach ($data as $key => $value) {
            $lowerKey = strtolower((string) $key);
            if (in_array($lowerKey, $sensitiveKeys, true) || str_contains($lowerKey, 'password') || str_contains($lowerKey, 'secret')) {
                $data[$key] = '***REDACTED***';
            } elseif (is_array($value)) {
                $data[$key] = self::sanitize($value);
            }
        }

        return $data;
    }
}
