<?php

namespace App\Console\Commands;

use App\Mail\VerifyEmailMailable;
use App\Models\Persona;
use App\Models\Rol;
use App\Models\Usuario;
use Illuminate\Console\Command;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Facades\Mail;
use Illuminate\Support\Facades\Schema;
use Illuminate\Support\Facades\Validator;
use Illuminate\Support\Str;
use Throwable;

class ProvisionInitialAdmin extends Command
{
    protected $signature = 'app:provision-initial-admin {--check : Verificar el destino sin realizar cambios}';

    protected $description = 'Verifica Neon o crea la cuenta inicial SUPER_ADMIN sin datos de demostración.';

    public function handle(): int
    {
        $host = $this->configuredHost();

        if (config('database.default') !== 'pgsql' || ! $this->isNeonHost($host)) {
            $this->error('Operación bloqueada: la conexión efectiva debe ser PostgreSQL en un host *.neon.tech.');

            return self::FAILURE;
        }

        try {
            $database = DB::connection()->selectOne('select current_database() as database')->database;
        } catch (Throwable $exception) {
            $this->error('No se pudo conectar al destino configurado ('.$exception::class.').');

            return self::FAILURE;
        }

        if (! $this->hasRequiredSchema()) {
            $this->error('El destino Neon no tiene todas las tablas/migraciones requeridas. No se realizaron cambios.');

            return self::FAILURE;
        }

        if ($this->option('check')) {
            $this->table(
                ['Dato', 'Valor'],
                [
                    ['Entorno Laravel', app()->environment()],
                    ['Conexión', config('database.default')],
                    ['Host', $host],
                    ['Base', $database],
                    ['Migraciones aplicadas', (string) DB::table('migrations')->count()],
                    ['Roles existentes', (string) DB::table('roles')->count()],
                    ['Usuarios existentes', (string) DB::table('usuarios')->count()],
                ]
            );

            return self::SUCCESS;
        }

        $attributes = $this->promptForAdminAttributes();
        $validator = Validator::make($attributes, [
            'documento' => ['required', 'string', 'max:50', 'unique:personas,documento'],
            'nombre' => ['required', 'string', 'max:100'],
            'apellido1' => ['required', 'string', 'max:100'],
            'apellido2' => ['nullable', 'string', 'max:100'],
            'telefono' => ['nullable', 'string', 'max:20'],
            'email' => ['required', 'email', 'max:100', 'unique:personas,email'],
            'nombre_usuario' => ['required', 'string', 'max:50', 'alpha_dash', 'unique:usuarios,nombre_usuario'],
        ]);

        if ($validator->fails()) {
            foreach ($validator->errors()->all() as $error) {
                $this->error($error);
            }

            return self::FAILURE;
        }

        $this->newLine();
        $this->table(
            ['Dato', 'Valor'],
            [
                ['Host Neon', $host],
                ['Base', $database],
                ['Usuario', $attributes['nombre_usuario']],
                ['Correo de activación', $attributes['email']],
                ['Rol', 'SUPER_ADMIN'],
            ]
        );

        if (! $this->confirm('¿Crear esta cuenta y enviar el código de activación?', false)) {
            $this->warn('No se realizaron cambios.');

            return self::SUCCESS;
        }

        $otp = sprintf('%06d', random_int(100000, 999999));

        try {
            $user = DB::transaction(function () use ($attributes, $otp): Usuario {
                $role = Rol::query()->firstOrCreate(
                    ['nombre' => 'SUPER_ADMIN'],
                    ['descripcion' => 'Super Administrador con acceso total', 'estado' => 'ACTIVO']
                );

                if ($role->estado === 'INACTIVO' && $role->usuarios()->exists()) {
                    throw new \RuntimeException('El rol SUPER_ADMIN está inactivo y ya tiene usuarios asignados.');
                }

                if ($role->estado === 'INACTIVO') {
                    $role->update(['estado' => 'ACTIVO']);
                }

                $person = Persona::query()->create([
                    'documento' => $attributes['documento'],
                    'nombre' => $attributes['nombre'],
                    'apellido1' => $attributes['apellido1'],
                    'apellido2' => $attributes['apellido2'] ?: null,
                    'telefono' => $attributes['telefono'] ?: null,
                    'email' => $attributes['email'],
                ]);

                $user = Usuario::query()->create([
                    'id_persona' => $person->id_persona,
                    'nombre_usuario' => $attributes['nombre_usuario'],
                    'password_hash' => Hash::make(Str::random(64)),
                    'estado' => 'ACTIVO',
                    'email_verification_token' => Hash::make($otp),
                    'email_verification_expires_at' => now()->addHours(24),
                ]);

                $user->roles()->attach($role->id_rol);

                return $user;
            });
        } catch (Throwable $exception) {
            $this->error('No se pudo crear la cuenta ('.$exception::class.'). No se enviaron correos.');

            return self::FAILURE;
        }

        try {
            Mail::to($attributes['email'])->send(new VerifyEmailMailable(
                $otp,
                $user->nombre_usuario,
                $user->nombre_completo,
                24
            ));
        } catch (Throwable $exception) {
            $this->error('La cuenta quedó pendiente de activación, pero no se pudo enviar el correo ('.$exception::class.').');
            $this->line('Solicita un nuevo código desde la pantalla de activación usando el nombre de usuario creado.');

            return self::FAILURE;
        }

        $this->info('Cuenta creada como SUPER_ADMIN. Revisa el correo para activar la cuenta y establecer una contraseña segura.');

        return self::SUCCESS;
    }

    private function configuredHost(): ?string
    {
        $connection = config('database.connections.pgsql', []);
        $url = $connection['url'] ?? null;
        $host = is_string($url) && $url !== ''
            ? parse_url($url, PHP_URL_HOST)
            : ($connection['host'] ?? null);

        return is_string($host) ? strtolower($host) : null;
    }

    private function isNeonHost(?string $host): bool
    {
        return $host !== null && str_ends_with($host, '.neon.tech');
    }

    private function hasRequiredSchema(): bool
    {
        foreach (['migrations', 'configuraciones', 'personas', 'usuarios', 'roles', 'usuario_rol'] as $table) {
            if (! Schema::hasTable($table)) {
                return false;
            }
        }

        return Schema::hasColumn('roles', 'estado')
            && Schema::hasColumn('usuarios', 'email_verified_at')
            && Schema::hasColumn('usuarios', 'email_verification_token')
            && Schema::hasColumn('usuarios', 'email_verification_expires_at');
    }

    /**
     * @return array<string, string|null>
     */
    private function promptForAdminAttributes(): array
    {
        return [
            'nombre_usuario' => trim((string) $this->ask('Nombre de usuario')),
            'documento' => trim((string) $this->ask('Documento de identidad')),
            'nombre' => trim((string) $this->ask('Nombre')),
            'apellido1' => trim((string) $this->ask('Primer apellido')),
            'apellido2' => trim((string) $this->ask('Segundo apellido (opcional)')),
            'telefono' => trim((string) $this->ask('Teléfono (opcional)')),
            'email' => trim((string) $this->ask('Correo personal para activar la cuenta')),
        ];
    }
}
