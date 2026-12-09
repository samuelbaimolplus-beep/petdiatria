<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

require dirname(__DIR__).'/vendor/autoload.php';

const NOMBRE_WORKFLOW = 'Petdiatría · Telegram · producción';
const NOMBRE_TABLA = 'petdiatria_telegram';
const COLUMNAS = [
    ['name' => 'canal', 'type' => 'string'],
    ['name' => 'estado', 'type' => 'string'],
    ['name' => 'vence', 'type' => 'date'],
];

function solicitud(Client $http, string $metodo, string $ruta, array $opciones = []): array
{
    $respuesta = $http->request($metodo, $ruta, $opciones);
    $estado = $respuesta->getStatusCode();
    if ($estado < 200 || $estado >= 300) {
        throw new RuntimeException("Solicitud rechazada con HTTP {$estado} ({$metodo}).");
    }

    $cuerpo = (string) $respuesta->getBody();

    return $cuerpo === '' ? [] : json_decode($cuerpo, true, flags: JSON_THROW_ON_ERROR);
}

function listado(Client $http, string $ruta, array $query = []): array
{
    $datos = [];
    do {
        $pagina = solicitud($http, 'GET', $ruta, ['query' => $query + array_filter(['limit' => 100, 'cursor' => $cursor ?? null])]);
        $datos = [...$datos, ...$pagina['data']];
        $cursor = $pagina['nextCursor'] ?? null;
    } while ($cursor);

    return $datos;
}

function recurso(array $elementos, string $nombre): ?array
{
    $coincidencias = array_values(array_filter($elementos, fn (array $item): bool => $item['name'] === $nombre && ! ($item['isArchived'] ?? false)));
    if (count($coincidencias) > 1) {
        throw new RuntimeException("Hay recursos duplicados con el nombre {$nombre}.");
    }

    return $coincidencias[0] ?? null;
}

function flujoProduccion(string $urlLaravel): array
{
    $origen = file_get_contents(__DIR__.'/petdiatria-telegram.json');
    $origen = str_replace('http://host.docker.internal:8000', $urlLaravel, $origen);
    $flujo = json_decode($origen, true, flags: JSON_THROW_ON_ERROR);
    $flujo = array_intersect_key($flujo, array_flip(['nodes', 'connections', 'settings']));
    $flujo['name'] = NOMBRE_WORKFLOW;
    $flujo['settings'] = array_replace($flujo['settings'], [
        'saveDataErrorExecution' => 'none',
        'saveDataSuccessExecution' => 'none',
        'saveManualExecutions' => false,
        'saveExecutionProgress' => false,
        'timezone' => 'America/La_Paz',
    ]);

    // La limpieza de estado puede ejecutarse sin reclamar entregas ni consultar a Laravel.
    $flujo['connections']['Limpiar cada 15 minutos']['main'][0] = array_values(array_filter(
        $flujo['connections']['Limpiar cada 15 minutos']['main'][0],
        fn (array $arista): bool => $arista['node'] === 'Eliminar estado vencido',
    ));
    unset($flujo['connections']['Buscar eventos de citas cada minuto']);
    foreach ($flujo['nodes'] as &$nodo) {
        unset($nodo['credentials']);
        if ($nodo['name'] === 'Buscar eventos de citas cada minuto') {
            $nodo['disabled'] = true;
        }
        if ($nodo['type'] === 'n8n-nodes-base.httpRequest') {
            // Mantener los Bearer de Laravel en el host de Petdiatría.
            $nodo['parameters']['options']['redirect']['redirect']['followRedirects'] = false;
        }
    }
    unset($nodo);

    if (preg_match('/host\.docker\.internal|localhost|127\.0\.0\.1/i', json_encode($flujo, JSON_THROW_ON_ERROR))) {
        throw new RuntimeException('El workflow contiene una referencia local.');
    }

    return $flujo;
}

function ambienteProduccion(): array
{
    $ruta = dirname(__DIR__).'/.env.n8n.production';
    if (!is_file($ruta) || is_link($ruta) || (fileperms($ruta) & 0777) !== 0600) {
        throw new RuntimeException('Configura .env.n8n.production con permisos 600.');
    }
    return Dotenv::parse(file_get_contents($ruta));
}

function configurar(array $flujo, array $env, string $urlLaravel, bool $preparar): void
{
    $url = rtrim($env['N8N_PRODUCTION_URL'] ?? '', '/');
    $admin = $env['N8N_ADMIN_API_KEY'] ?? '';
    $rutaAdmin = getenv('HOME').'/.petdiatria-n8n-api-key';
    if ($admin === '' && is_file($rutaAdmin) && !is_link($rutaAdmin) && (fileperms($rutaAdmin) & 0777) === 0600) {
        $admin = trim(file_get_contents($rutaAdmin));
    }
    $bearer = $env['N8N_API_TOKEN'] ?? '';
    $bot = $env['TELEGRAM_TEST_BOT_TOKEN'] ?? '';
    if (!preg_match('~^https://petdiatria-n8n(?:-[a-z0-9]+)?\.onrender\.com$~D', $url)
        || $admin === '' || !preg_match('/^[a-f0-9]{64}$/D', $bearer)
        || ((!$preparar || $bot !== '') && !preg_match('/^[0-9]+:[A-Za-z0-9_-]+$/D', $bot))) {
        throw new RuntimeException('Faltan la URL de n8n en Render o las credenciales privadas para esta operación.');
    }

    $opciones = ['allow_redirects' => false, 'http_errors' => false, 'timeout' => 20];
    if ($bot !== '') {
        $telegram = new Client($opciones + ['base_uri' => "https://api.telegram.org/bot{$bot}/"]);
        $identidad = solicitud($telegram, 'GET', 'getMe')['result'] ?? [];
        if (empty($identidad['is_bot']) || empty($identidad['username']) || strcasecmp($identidad['username'], 'PetdiatriaBot') === 0) {
            throw new RuntimeException('Se requiere un bot independiente de @PetdiatriaBot.');
        }
        $webhook = solicitud($telegram, 'GET', 'getWebhookInfo')['result'] ?? [];
        if (!array_key_exists('url', $webhook) || $webhook['url'] !== '') {
            throw new RuntimeException('El bot de pruebas ya tiene un webhook registrado.');
        }
    }

    $laravel = new Client(['timeout' => 65] + $opciones + ['base_uri' => $urlLaravel.'/']);
    $rutaPing = 'api/integraciones/n8n/ping';
    $codigoAnonimo = $codigoBearer = null;
    try {
        $codigoAnonimo = $laravel->get($rutaPing, ['headers' => ['Accept' => 'application/json']])->getStatusCode();
        $codigoBearer = $laravel->get($rutaPing, ['headers' => [
            'Accept' => 'application/json', 'Authorization' => 'Bearer '.$bearer,
        ]])->getStatusCode();
    } catch (GuzzleException $error) {
        if (!$preparar) {
            throw $error;
        }
    }
    $laravelAutenticado = $codigoAnonimo === 401 && $codigoBearer === 200;
    if (!$preparar && !$laravelAutenticado) {
        throw new RuntimeException('Laravel aún no acepta la credencial Bearer de producción.');
    }

    $api = new Client($opciones + [
        'base_uri' => $url.'/api/v1/',
        'headers' => ['X-N8N-API-KEY' => $admin, 'Accept' => 'application/json'],
    ]);
    $existente = recurso(listado($api, 'workflows', ['excludePinnedData' => 'true']), NOMBRE_WORKFLOW);
    $flujoInicial = $existente ?? solicitud($api, 'POST', 'workflows', ['json' => $flujo]);
    $rutaWorkflow = 'workflows/'.rawurlencode($flujoInicial['id']);
    $actual = solicitud($api, 'GET', $rutaWorkflow, ['query' => ['excludePinnedData' => 'true']]);
    if (!empty($actual['active']) || !empty($actual['activeVersionId'])) {
        throw new RuntimeException('El workflow de producción está activo. Desactívalo en n8n antes de actualizarlo.');
    }
    $proyectos = array_values(array_filter($actual['shared'] ?? [], fn (array $item): bool => $item['role'] === 'workflow:owner'));
    if (count($proyectos) !== 1) {
        throw new RuntimeException('No se pudo identificar el proyecto propietario del workflow.');
    }
    $proyecto = $proyectos[0]['projectId'];
    $tablas = array_filter(listado($api, 'data-tables'), fn (array $item): bool => $item['projectId'] === $proyecto);
    $tabla = recurso($tablas, NOMBRE_TABLA) ?? solicitud($api, 'POST', 'data-tables', ['json' => [
        'name' => NOMBRE_TABLA, 'projectId' => $proyecto, 'columns' => COLUMNAS,
    ]]);
    $rutaTabla = 'data-tables/'.rawurlencode($tabla['id']);
    $tipos = array_column(solicitud($api, 'GET', $rutaTabla)['columns'] ?? [], 'type', 'name');
    foreach (COLUMNAS as $columna) {
        $tipo = $tipos[$columna['name']] ?? null;
        if ($tipo === null) {
            solicitud($api, 'POST', $rutaTabla.'/columns', ['json' => $columna]);
        } elseif ($tipo !== $columna['type']) {
            throw new RuntimeException('La tabla existente tiene un tipo de columna incompatible.');
        }
    }
    $tipos = array_column(solicitud($api, 'GET', $rutaTabla)['columns'] ?? [], 'type', 'name');
    if (array_intersect_key($tipos, array_column(COLUMNAS, 'type', 'name')) != array_column(COLUMNAS, 'type', 'name')) {
        throw new RuntimeException('La API no confirmó las tres columnas requeridas.');
    }

    $credenciales = array_filter(listado($api, 'credentials'), fn (array $item): bool =>
        in_array($proyecto, array_column($item['shared'] ?? [], 'projectId'), true));
    $datos = [
        'httpHeaderAuth' => ['Petdiatría producción · Bearer Laravel', ['name' => 'Authorization', 'value' => 'Bearer '.$bearer]],
    ];
    if ($bot !== '') {
        $datos['telegramApi'] = ['Petdiatría producción · bot de pruebas', ['accessToken' => $bot]];
    }
    $nodosActuales = array_column($actual['nodes'], null, 'name');
    foreach ($datos as $tipo => [$nombre, $campos]) {
        $existente = recurso($credenciales, $nombre);
        $payload = ['name' => $nombre, 'type' => $tipo, 'data' => $campos];
        if ($existente !== null && $existente['type'] !== $tipo) {
            throw new RuntimeException('Una credencial de producción existente tiene un tipo incompatible.');
        }
        $credencial = $existente === null
            ? solicitud($api, 'POST', 'credentials', ['json' => $payload + ['projectId' => $proyecto]])
            : solicitud($api, 'PATCH', 'credentials/'.rawurlencode($existente['id']), ['json' => $payload]);
        $referencias[$tipo] = ['id' => $credencial['id'] ?? $existente['id'], 'name' => $nombre];
    }

    foreach ($flujo['nodes'] as &$nodo) {
        $tipo = str_replace('n8n-nodes-base.', '', $nodo['type']);
        if (in_array($tipo, ['telegram', 'telegramTrigger'], true)) {
            $telegramApi = $referencias['telegramApi'] ?? $nodosActuales[$nodo['name']]['credentials']['telegramApi'] ?? null;
            if ($telegramApi !== null) {
                $nodo['credentials']['telegramApi'] = $telegramApi;
            }
        } elseif ($tipo === 'httpRequest') {
            $nodo['credentials']['httpHeaderAuth'] = $referencias['httpHeaderAuth'];
        } elseif ($tipo === 'dataTable') {
            $nodo['parameters']['dataTableId'] = ['__rl' => true, 'mode' => 'id', 'value' => $tabla['id']];
        }
    }
    unset($nodo);

    solicitud($api, 'PUT', $rutaWorkflow, ['query' => ['publishIfActive' => 'false'], 'json' => $flujo]);
    $guardado = solicitud($api, 'GET', $rutaWorkflow, ['query' => ['excludePinnedData' => 'true']]);
    if (!empty($guardado['active']) || !empty($guardado['activeVersionId'])
        || count($guardado['nodes']) !== count($flujo['nodes']) || $guardado['connections'] != $flujo['connections']) {
        throw new RuntimeException('La API no confirmó el workflow completo e inactivo.');
    }
    $esperados = array_column($flujo['nodes'], null, 'name');
    foreach ($guardado['nodes'] as $nodo) {
        $esperado = $esperados[$nodo['name']];
        if (($nodo['credentials'] ?? []) !== ($esperado['credentials'] ?? [])
            || ($nodo['parameters']['dataTableId'] ?? null) !== ($esperado['parameters']['dataTableId'] ?? null)) {
            throw new RuntimeException('La API no confirmó las referencias de todos los nodos.');
        }
    }
    echo 'Workflow inactivo con '.count($flujo['nodes'])." nodos. Data Table y referencias verificadas.\n";
    echo $laravelAutenticado ? "Laravel aceptó el Bearer de producción.\n" : 'Laravel con Bearer: '.($codigoBearer ?? 'sin respuesta').'.'.PHP_EOL;
    echo $bot === '' ? "Falta el token del bot de pruebas en el archivo privado.\n" : "Bot de pruebas verificado y sin webhook.\n";
}

try {
    $env = ambienteProduccion();
    $urlLaravel = rtrim($env['PETDIATRIA_PRODUCTION_URL'] ?? '', '/');
    $urlN8n = rtrim($env['N8N_PRODUCTION_URL'] ?? '', '/');
    if (!preg_match('~^https://[a-z0-9-]+\.onrender\.com$~D', $urlLaravel) || $urlLaravel === $urlN8n) {
        throw new RuntimeException('Configura PETDIATRIA_PRODUCTION_URL con el dominio HTTPS de Laravel en Render.');
    }
    $flujo = flujoProduccion($urlLaravel);
    if ($argc === 2 && $argv[1] === '--exportar') {
        echo json_encode($flujo + ['active' => false], JSON_PRETTY_PRINT | JSON_UNESCAPED_UNICODE | JSON_UNESCAPED_SLASHES | JSON_THROW_ON_ERROR).PHP_EOL;
    } elseif ($argc === 2 && in_array($argv[1], ['--preparar', '--configurar'], true)) {
        configurar($flujo, $env, $urlLaravel, $argv[1] === '--preparar');
    } else {
        throw new RuntimeException('Usa --exportar, --preparar o --configurar.');
    }
} catch (Throwable $error) {
    $mensaje = $error instanceof RuntimeException && !($error instanceof GuzzleException)
        ? $error->getMessage()
        : 'No se pudo completar la operación. Verifica el acceso y los recursos de n8n.';
    fwrite(STDERR, $mensaje.PHP_EOL);
    exit(1);
}
