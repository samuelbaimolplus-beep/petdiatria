<?php

// Herramienta local: no publica datos ni modifica la base origen.
require dirname(__DIR__).'/vendor/autoload.php';

use Illuminate\Contracts\Console\Kernel;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Symfony\Component\Process\Process;

function ejecutarPg(string $binario, array $argumentos, array $variables, string $pgBin): string
{
    $ruta = $pgBin === '' ? $binario : rtrim($pgBin, '/\\').DIRECTORY_SEPARATOR.$binario.(PHP_OS_FAMILY === 'Windows' ? '.exe' : '');
    $proceso = new Process([$ruta, ...$argumentos], null, $variables, null, 600);
    $proceso->run();
    if (! $proceso->isSuccessful()) {
        // No mostrar comandos ni errores de conexión que pudieran contener secretos.
        throw new RuntimeException($binario.' falló (código '.$proceso->getExitCode().'). Revisa credenciales, versión de PostgreSQL, conexión y permisos.');
    }

    return $proceso->getOutput();
}

try {
    $accion = $argv[1] ?? 'ayuda';
    if (! in_array($accion, ['exportar', 'restaurar', 'verificar'], true)) {
        echo 'Uso: php deploy/neon.php exportar|restaurar|verificar [archivo.backup]', PHP_EOL;
        echo 'Origen: .env local. Destino: NEON_DB_URL en .env.neon. La restauración exige una base Neon vacía.', PHP_EOL;
        exit($accion === 'ayuda' ? 0 : 1);
    }
    $raiz = dirname(__DIR__);
    $extra = is_file($raiz.'/.env.neon') ? Dotenv\Dotenv::parse(file_get_contents($raiz.'/.env.neon')) : [];
    $pgBin = $extra['PG_BIN'] ?? getenv('PG_BIN') ?: '';
    $archivo = $argv[2] ?? $raiz.'/storage/app/despliegue/imp01-neon.backup';
    $aplicacion = require $raiz.'/bootstrap/app.php';
    $aplicacion->make(Kernel::class)->bootstrap();

    if ($accion === 'exportar') {
        $conexion = DB::connection();
        $config = $conexion->getConfig();
        if ($conexion->getDriverName() !== 'pgsql' || $config['database'] !== 'petdiatria_revision11_imp01_correcciones_datos') {
            throw new RuntimeException('El origen debe ser petdiatria_revision11_imp01_correcciones_datos en PostgreSQL.');
        }
        if (file_exists($archivo)) {
            throw new RuntimeException('El archivo ya existe. Indica otro nombre para conservar el respaldo anterior.');
        }
        if (! is_dir(dirname($archivo)) && ! mkdir(dirname($archivo), 0700, true)) {
            throw new RuntimeException('No se pudo crear el directorio del respaldo.');
        }
        $variables = [
            'PGHOST' => (string) $config['host'], 'PGPORT' => (string) $config['port'],
            'PGDATABASE' => (string) $config['database'], 'PGUSER' => (string) $config['username'],
            'PGPASSWORD' => (string) $config['password'], 'PGSSLMODE' => $config['sslmode'] ?? 'prefer',
            'PGCONNECT_TIMEOUT' => '20',
        ];
        ejecutarPg('pg_dump', ['--no-password', '--format=custom', '--no-owner', '--no-acl', '--no-tablespaces',
            '--exclude-table-data=public.sessions', '--exclude-table-data=public.password_reset_tokens',
            '--exclude-table-data=public.cache', '--exclude-table-data=public.cache_locks',
            '--file='.$archivo], $variables, $pgBin);
        ejecutarPg('pg_restore', ['--list', $archivo], [], $pgBin);
        echo 'Respaldo IMP01 creado: '.$archivo, PHP_EOL;
        echo 'SHA256: '.hash_file('sha256', $archivo), PHP_EOL;
        echo 'Incluye esquema y datos; excluye sesiones, tokens de recuperación y caché.', PHP_EOL;
        exit(0);
    }

    $url = $extra['NEON_DB_URL'] ?? getenv('NEON_DB_URL') ?: '';
    $partes = parse_url($url);
    if (! $partes || ! in_array($partes['scheme'] ?? '', ['postgres', 'postgresql'], true)
        || ! str_ends_with($partes['host'] ?? '', '.neon.tech') || str_contains($partes['host'], '-pooler')
        || empty($partes['user']) || empty($partes['pass']) || empty($partes['path'])) {
        throw new RuntimeException('Configura NEON_DB_URL con la URL directa de Neon (sin -pooler), usuario, contraseña y base.');
    }
    parse_str($partes['query'] ?? '', $opciones);
    if (! in_array($opciones['sslmode'] ?? '', ['require', 'verify-ca', 'verify-full'], true)) {
        throw new RuntimeException('NEON_DB_URL debe incluir sslmode=require o más estricto.');
    }
    $variables = [
        'PGHOST' => $partes['host'], 'PGPORT' => (string) ($partes['port'] ?? 5432),
        'PGDATABASE' => rawurldecode(ltrim($partes['path'], '/')), 'PGUSER' => rawurldecode($partes['user']),
        'PGPASSWORD' => rawurldecode($partes['pass']), 'PGSSLMODE' => $opciones['sslmode'], 'PGCONNECT_TIMEOUT' => '30',
    ];
    if (isset($opciones['channel_binding'])) {
        $variables['PGCHANNELBINDING'] = $opciones['channel_binding'];
    }
    if ($accion === 'restaurar') {
        if (! is_file($archivo)) {
            throw new RuntimeException('No existe el respaldo. Ejecuta primero exportar.');
        }
        $tablas = trim(ejecutarPg('psql', ['-X', '--no-password', '-v', 'ON_ERROR_STOP=1', '-tA', '-c',
            "select count(*) from pg_tables where schemaname not in ('pg_catalog', 'information_schema')"], $variables, $pgBin));
        if ($tablas !== '0') {
            throw new RuntimeException('Neon ya contiene tablas. Usa una base vacía; no se eliminará ni sobrescribirá ninguna tabla.');
        }
        ejecutarPg('pg_restore', ['--no-password', '--dbname='.$variables['PGDATABASE'], '--no-owner', '--no-acl', '--no-tablespaces', '--single-transaction', '--exit-on-error', $archivo], $variables, $pgBin);
        echo 'Restauración finalizada en Neon.', PHP_EOL;
    }
    echo ejecutarPg('psql', ['-X', '--no-password', '-v', 'ON_ERROR_STOP=1', '-c',
        "select (select count(*) from pg_tables where schemaname='public') as tablas, (select count(*) from pacientes) as pacientes, (select count(*) from profesionales) as profesionales, (select count(*) from servicios) as servicios"], $variables, $pgBin);
} catch (Throwable $error) {
    // Los errores de los procesos ya se han reducido a mensajes sin credenciales.
    fwrite(STDERR, $error instanceof RuntimeException && ! $error instanceof QueryException
        ? $error->getMessage().PHP_EOL : 'No se pudo completar la operación. Revisa la configuración y la conexión.'.PHP_EOL);
    exit(1);
}
