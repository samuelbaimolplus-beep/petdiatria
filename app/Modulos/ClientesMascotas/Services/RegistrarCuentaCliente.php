<?php

namespace App\Modulos\ClientesMascotas\Services;

use App\Modulos\AdministracionSeguridad\Models\Usuario;
use App\Modulos\AdministracionSeguridad\Services\AuditService;
use App\Modulos\ClientesMascotas\Models\Persona;
use App\Modulos\Integraciones\Models\VerificacionN8n;
use Illuminate\Contracts\Encryption\DecryptException;
use Illuminate\Database\UniqueConstraintViolationException;
use Illuminate\Support\Facades\Crypt;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;
use Illuminate\Validation\ValidationException;

class RegistrarCuentaCliente
{
    public const CAMPOS = ['documento', 'nombre', 'apellido1', 'apellido2', 'telefono', 'email', 'direccion'];

    public const REQUIERE_ADMIN = 'Para reutilizar una identidad del personal, solicita la intervención de un administrador autorizado.';
    public const DUPLICADA = 'Ya existe una cuenta de cliente. Usa el inicio de sesión o la recuperación de contraseña.';

    public function puedeReutilizar(Usuario $usuario): bool
    {
        return $usuario->isAdministrator() && $usuario->canAccessModule('clientes', 'write') && Usuario::tiposDisponibles();
    }

    public function buscar(Usuario $actor, string $documento): array
    {
        abort_unless($this->puedeReutilizar($actor), 403);
        $persona = Persona::where('documento', $documento)
            ->whereHas('usuarios', fn ($usuarios) => $usuarios->internas())->first();
        if (! $persona) {
            throw ValidationException::withMessages(['documento' => 'No se encontró una persona del personal con ese carnet.']);
        }
        $this->comprobarSinCuenta($persona);

        return [
            'datos' => $persona->only(self::CAMPOS),
            'seleccion' => Crypt::encryptString(json_encode([
                'actor' => $actor->getKey(),
                'persona' => $persona->getKey(),
                'huella' => $this->huella($persona),
                'expira' => now()->addMinutes(15)->timestamp,
            ], JSON_THROW_ON_ERROR)),
        ];
    }

    public function seleccion(Usuario $actor, string $token): array
    {
        abort_unless($this->puedeReutilizar($actor), 403);
        try {
            $datos = json_decode(Crypt::decryptString($token), true, flags: JSON_THROW_ON_ERROR);
            if (($datos['actor'] ?? null) === $actor->getKey() && ($datos['expira'] ?? 0) > now()->timestamp) {
                return $datos;
            }
        } catch (DecryptException|\JsonException) {
        }

        throw ValidationException::withMessages(['seleccion' => 'La selección expiró o no es válida. Busca nuevamente el carnet original.']);
    }

    public function ejecutar(Usuario $actor, array $datos, ?array $seleccion): Usuario
    {
        abort_unless(Usuario::tiposDisponibles() && $actor->canAccessModule('clientes', 'write'), 403);
        abort_if($seleccion && ! $this->puedeReutilizar($actor), 403);

        try {
            return DocumentoPersona::guardar(fn () => DB::transaction(function () use ($datos, $seleccion): Usuario {
                $campos = array_intersect_key($datos, array_flip(self::CAMPOS));
                if ($seleccion) {
                    $persona = Persona::whereKey($seleccion['persona'])->lockForUpdate()->firstOrFail();
                    $this->comprobarSinCuenta($persona);
                    if (! hash_equals($seleccion['huella'], $this->huella($persona)) || ! $persona->usuarios()->internas()->exists()) {
                        throw ValidationException::withMessages(['seleccion' => 'La identidad cambió. Busca nuevamente el carnet y revisa los datos.']);
                    }

                    $persona->fill($campos);
                    if ($persona->isDirty()) {
                        if (! ($datos['confirmar_cambios'] ?? false)) {
                            throw ValidationException::withMessages(['confirmar_cambios' => 'Confirma los cambios en los datos personales compartidos.']);
                        }
                        $cambios = array_keys($persona->getDirty());
                        $persona->save();
                        if (array_intersect($cambios, ['documento', 'email'])) {
                            VerificacionN8n::where('id_propietario', $persona->getKey())
                                ->whereNull('verificado_en')->update(['expira_en' => now()]);
                        }
                        AuditService::log('MODIFICAR_IDENTIDAD_COMPARTIDA', 'CLIENTES', ['campos' => $cambios], $persona);
                    }
                } else {
                    $persona = Persona::create($campos);
                }

                app(RegistrarPropietario::class)->ficha($persona);

                $cliente = Usuario::create([
                    'id_persona' => $persona->getKey(),
                    'tipo_cuenta' => Usuario::CLIENTE,
                    'nombre_usuario' => $datos['nombre_usuario'],
                    'correo_seguridad' => $persona->email,
                    'password_hash' => Hash::make(Str::random(64)),
                    'estado' => Usuario::PENDIENTE_ACTIVACION,
                ]);
                AuditService::log('CREAR_CUENTA_CLIENTE', 'CLIENTES', ['id_persona' => $persona->getKey()], $cliente);

                return $cliente;
            }, 3));
        } catch (UniqueConstraintViolationException $e) {
            $detalle = $e->errorInfo[2] ?? '';
            if (str_contains($detalle, 'usuarios_id_persona_tipo_cuenta_unique')) {
                throw ValidationException::withMessages(['documento' => self::DUPLICADA]);
            }
            if (str_contains($detalle, 'usuarios_nombre_usuario_unique')) {
                throw ValidationException::withMessages(['nombre_usuario' => 'Este nombre de usuario ya está en uso.']);
            }
            throw $e;
        }
    }

    private function comprobarSinCuenta(Persona $persona): void
    {
        if ($persona->usuarios()->where('tipo_cuenta', Usuario::CLIENTE)->exists()) {
            throw ValidationException::withMessages(['documento' => self::DUPLICADA]);
        }
    }

    private function huella(Persona $persona): string
    {
        return hash('sha256', json_encode($persona->only(self::CAMPOS), JSON_THROW_ON_ERROR));
    }
}
