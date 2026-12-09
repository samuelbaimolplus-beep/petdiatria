<?php

declare(strict_types=1);

use App\Support\BaseDatosPruebas;
use Dotenv\Dotenv;

require dirname(__DIR__).'/vendor/autoload.php';

define('PETDIATRIA_PHPUNIT', true);

$raiz = dirname(__DIR__);
$perfil = getenv('PETDIATRIA_TEST_PROFILE') ?: 'sqlite';
if (! in_array($perfil, ['sqlite', 'pgsql'], true)) {
    throw new RuntimeException('Perfil de base de datos de pruebas no autorizado.');
}

$privado = Dotenv::createArrayBacked($raiz, '.env.testing')->safeLoad();
if ($perfil === 'pgsql'
    && (($privado['DB_DATABASE'] ?? '') !== BaseDatosPruebas::BASE_POSTGRES
        || ($privado['DB_USERNAME'] ?? '') !== BaseDatosPruebas::ROL_POSTGRES
        || ($privado['DB_HOST'] ?? '') !== '127.0.0.1'
        || ($privado['DB_PORT'] ?? '') !== '5443'
        || empty($privado['DB_PASSWORD']))) {
    throw new RuntimeException('El perfil PostgreSQL requiere la base y las credenciales exclusivas de pruebas en .env.testing.');
}

$variables = [
    'APP_ENV' => 'testing',
    'APP_KEY' => $privado['APP_KEY'] ?? 'base64:FYd94Y0CE3AIoxezDGyOt6x36aHsEf5UEBcESBODsWU=',
    'APP_RUNNING_IN_CONSOLE' => 'true',
    'APP_CONFIG_CACHE' => sys_get_temp_dir().'/petdiatria-test-config-'.bin2hex(random_bytes(12)).'.php',
    'DB_CONNECTION' => $perfil,
    'DB_DATABASE' => $perfil === 'pgsql' ? BaseDatosPruebas::BASE_POSTGRES : ':memory:',
    'DB_HOST' => '127.0.0.1',
    'DB_PORT' => '5443',
    'DB_USERNAME' => BaseDatosPruebas::ROL_POSTGRES,
    'DB_PASSWORD' => $perfil === 'pgsql' ? $privado['DB_PASSWORD'] : '',
    'DB_URL' => '',
    'DATABASE_URL' => '',
    'BCRYPT_ROUNDS' => '4',
    'CACHE_STORE' => 'array',
    'MAIL_MAILER' => 'array',
    'PULSE_ENABLED' => 'false',
    'QUEUE_CONNECTION' => 'sync',
    'SESSION_DRIVER' => 'array',
    'TELESCOPE_ENABLED' => 'false',
    'N8N_RECORDATORIOS_ACTIVOS' => 'false',
    'N8N_OTP_EMAIL_ENABLED' => 'false',
    'N8N_API_TOKEN' => '',
];
foreach ($variables as $clave => $valor) {
    putenv($clave.'='.$valor);
    $_ENV[$clave] = $valor;
    $_SERVER[$clave] = $valor;
}
