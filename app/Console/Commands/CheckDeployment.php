<?php

namespace App\Console\Commands;

use Illuminate\Console\Command;
use Illuminate\Encryption\Encrypter;
use Illuminate\Support\Facades\DB;
use Throwable;

class CheckDeployment extends Command
{
    protected $signature = 'deploy:check {--sin-bd : Validar configuración y archivos sin conectarse a la base}';

    protected $description = 'Verifica la configuración de producción y el esquema IMP01 sin modificar datos.';

    public function handle(): int
    {
        $errores = [];
        if (! app()->environment('production')) {
            $errores[] = 'APP_ENV debe ser production.';
        }
        if (config('app.debug')) {
            $errores[] = 'APP_DEBUG debe ser false.';
        }
        $url = (string) config('app.url');
        if (! filter_var($url, FILTER_VALIDATE_URL) || parse_url($url, PHP_URL_SCHEME) !== 'https'
            || in_array(parse_url($url, PHP_URL_HOST), ['localhost', '127.0.0.1', 'TU-SERVICIO.onrender.com'], true)) {
            $errores[] = 'APP_URL debe contener el dominio HTTPS real de Render o el dominio propio.';
        }
        $key = (string) config('app.key');
        $key = str_starts_with($key, 'base64:') ? base64_decode(substr($key, 7), true) : $key;
        if ($key === false || ! Encrypter::supported($key, config('app.cipher'))) {
            $errores[] = 'APP_KEY falta o no es válida. Generarla con php artisan key:generate --show.';
        }
        if (! config('app.force_https') || ! config('session.secure')) {
            $errores[] = 'FORCE_HTTPS y SESSION_SECURE_COOKIE deben ser true.';
        }
        if (config('session.driver') !== 'database' || config('cache.default') !== 'database') {
            $errores[] = 'SESSION_DRIVER y CACHE_STORE deben ser database para conservar sesiones y bloqueos.';
        }
        if (config('queue.default') !== 'sync') {
            $errores[] = 'Este despliegue usa QUEUE_CONNECTION=sync. Para cambiarlo se necesita configurar un worker.';
        }
        $mailer = config('mail.default');
        if ($mailer === 'smtp') {
            foreach (['host', 'username', 'password'] as $campo) {
                if (! filled(config('mail.mailers.smtp.'.$campo))) {
                    $errores[] = 'Falta configurar MAIL_'.strtoupper($campo).'.';
                }
            }
        } elseif ($mailer === 'resend') {
            if (! filled(config('services.resend.key'))) {
                $errores[] = 'Falta configurar RESEND_API_KEY.';
            }
        } elseif ($mailer === 'log') {
            $this->warn('MAIL_MAILER=log: los códigos de acceso y recuperación no se enviarán por correo.');
        }
        if (in_array($mailer, ['smtp', 'resend'], true) && ! filter_var(config('mail.from.address'), FILTER_VALIDATE_EMAIL)) {
            $errores[] = 'MAIL_FROM_ADDRESS debe ser una dirección válida.';
        }
        if (! is_file(public_path('build/manifest.json'))) {
            $errores[] = 'Faltan los recursos compilados: ejecutar npm run build.';
        }
        foreach ([storage_path('app/public'), storage_path('app/private'), storage_path('framework/views'), base_path('bootstrap/cache')] as $ruta) {
            if (! is_dir($ruta) || ! is_writable($ruta)) {
                $errores[] = 'Directorio inexistente o sin permiso de escritura: '.str_replace(base_path().DIRECTORY_SEPARATOR, '', $ruta);
            }
        }
        if (config('database.default') !== 'pgsql') {
            $errores[] = 'DB_CONNECTION debe ser pgsql.';
        } elseif (! $this->option('sin-bd')) {
            try {
                $conexion = DB::connection();
                $conexion->selectOne('select 1');
                if (! in_array($conexion->getConfig('sslmode'), ['require', 'verify-ca', 'verify-full'], true)) {
                    $errores[] = 'La conexión de producción debe usar TLS: DB_SSLMODE=require o más estricto.';
                }
                $schema = $conexion->getSchemaBuilder();
                foreach (['usuarios', 'roles', 'pacientes', 'servicios', 'profesionales', 'profesional_servicio', 'citas', 'atenciones', 'sessions', 'cache', 'cache_locks', 'tarifas_servicio_especie', 'operaciones_inventario', 'contratos_suscripcion'] as $tabla) {
                    if (! $schema->hasTable($tabla)) {
                        $errores[] = 'Falta la tabla '.$tabla.'. Restaurar la base IMP01 antes de desplegar.';
                    }
                }
            } catch (Throwable) {
                // No imprimir la excepción: algunos controladores incluyen credenciales en ella.
                $errores[] = 'No se pudo verificar PostgreSQL. Revisar DB_URL, TLS y disponibilidad de Neon.';
            }
        }
        foreach ($errores as $error) {
            $this->error($error);
        }
        if ($errores !== []) {
            return self::FAILURE;
        }
        $this->info($this->option('sin-bd') ? 'Configuración y archivos válidos; base de datos sin verificar.' : 'Configuración, archivos y esquema IMP01 verificados.');

        return self::SUCCESS;
    }
}
