<?php

declare(strict_types=1);

use Dotenv\Dotenv;
use GuzzleHttp\Client;
use GuzzleHttp\Exception\GuzzleException;

require dirname(__DIR__).'/vendor/autoload.php';

$env = Dotenv::createArrayBacked(dirname(__DIR__))->safeLoad();
$clave = $env['N8N_ADMIN_API_KEY'] ?? '';
$token = $env['N8N_API_TOKEN'] ?? '';
if ($clave === '' || $token === '') {
    fwrite(STDERR, "Falta N8N_ADMIN_API_KEY o N8N_API_TOKEN en el .env local.\n");
    exit(1);
}

$http = new Client([
    'base_uri' => 'http://127.0.0.1:5678/api/v1/',
    'headers' => ['X-N8N-API-KEY' => $clave, 'Accept' => 'application/json'],
    'allow_redirects' => false,
    'http_errors' => false,
    'timeout' => 15,
]);

function api(Client $http, string $method, string $path, ?array $json = null, array $query = []): array
{
    $response = $http->request($method, $path, ['query' => $query] + ($json === null ? [] : ['json' => $json]));
    $status = $response->getStatusCode();
    if ($status < 200 || $status >= 300) {
        throw new RuntimeException("n8n devolvió HTTP {$status} en {$method} {$path}.");
    }

    $body = (string) $response->getBody();

    return $body === '' ? [] : json_decode($body, true, flags: JSON_THROW_ON_ERROR);
}

function listado(Client $http, string $ruta, array $query = []): array
{
    $pagina = [];
    do {
        $cursor = $pagina['nextCursor'] ?? null;
        $pagina = api($http, 'GET', $ruta, query: $query + array_filter(['limit' => 100, 'cursor' => $cursor]));
        $datos = [...($datos ?? []), ...($pagina['data'] ?? [])];
    } while (! empty($pagina['nextCursor']));

    return $datos;
}

function unico(array $datos, string $recurso): array
{
    if (count($datos) !== 1) {
        throw new RuntimeException("Se esperaba exactamente un recurso para {$recurso}. Encontrados: ".count($datos).'.');
    }

    return array_values($datos)[0];
}

function credencialesEnNodos(array $nodos, string $tipo): array
{
    $ids = [];
    foreach ($nodos as $nodo) {
        $id = $nodo['credentials'][$tipo]['id'] ?? null;
        if ($id !== null) {
            $ids[$id] = true;
        }
    }

    return array_keys($ids);
}

function activo(array $workflow): bool
{
    return ! empty($workflow['activeVersionId']) || ($workflow['active'] ?? false);
}

try {
    $archivo = json_decode(file_get_contents(__DIR__.'/petdiatria-telegram.json'), true, flags: JSON_THROW_ON_ERROR);
    $workflows = listado($http, 'workflows', ['excludePinnedData' => 'true']);
    $indice = unico(array_filter($workflows, fn (array $w): bool => $w['name'] === $archivo['name'] && ! ($w['isArchived'] ?? false)), 'el workflow importado de Petdiatría');
    $ruta = 'workflows/'.rawurlencode($indice['id']);
    $actual = api($http, 'GET', $ruta, query: ['excludePinnedData' => 'true']);
    $proyecto = unico(array_filter($actual['shared'] ?? [], fn (array $s): bool => $s['role'] === 'workflow:owner'), 'el proyecto del workflow')['projectId'];
    $credenciales = listado($http, 'credentials');

    $candidatas = credencialesEnNodos($actual['nodes'], 'telegramApi');
    if ($candidatas === []) {
        $candidatas = array_unique(array_merge(...array_map(
            fn (array $w): array => activo($w) ? credencialesEnNodos($w['activeVersion']['nodes'] ?? $w['nodes'] ?? [], 'telegramApi') : [],
            $workflows,
        )));
    }
    $telegram = unico(array_filter($credenciales, fn (array $c): bool => $c['type'] === 'telegramApi'
        && ($candidatas === [] || in_array($c['id'], $candidatas, true))), 'la credencial de Telegram existente');

    $anteriores = array_values(array_filter($workflows, fn (array $w): bool => $w['id'] !== $actual['id'] && activo($w)
        && in_array($telegram['id'], credencialesEnNodos($w['activeVersion']['nodes'] ?? $w['nodes'] ?? [], 'telegramApi'), true)));
    if (count($anteriores) > 1 || (activo($actual) && count($anteriores) > 0)) {
        throw new RuntimeException('Hay varios workflows activos con la misma credencial. Identifica el que administra el webhook antes de publicar.');
    }

    $columnas = [
        ['name' => 'canal', 'type' => 'string'],
        ['name' => 'estado', 'type' => 'string'],
        ['name' => 'vence', 'type' => 'date'],
    ];
    $tablas = array_values(array_filter(listado($http, 'data-tables'), fn (array $t): bool => $t['name'] === 'petdiatria_telegram' && $t['projectId'] === $proyecto));
    $tabla = $tablas === []
        ? api($http, 'POST', 'data-tables', ['name' => 'petdiatria_telegram', 'projectId' => $proyecto, 'columns' => $columnas])
        : unico($tablas, 'la tabla de estado');
    $rutaColumnas = 'data-tables/'.rawurlencode($tabla['id']).'/columns';
    $tipos = array_column($tabla['columns'] ?? [], 'type', 'name');
    foreach ($columnas as $columna) {
        $nombre = $columna['name'];
        if (! isset($tipos[$nombre])) {
            api($http, 'POST', $rutaColumnas, $columna);
        } elseif ($tipos[$nombre] !== $columna['type']) {
            throw new RuntimeException("La columna {$nombre} tiene otro tipo. Se conservó la tabla existente.");
        }
    }

    $nombre = 'Petdiatría · Laravel Header Auth';
    $enUso = credencialesEnNodos($actual['nodes'], 'httpHeaderAuth');
    $headers = array_values(array_filter($credenciales, fn (array $c): bool => $c['type'] === 'httpHeaderAuth'
        && (in_array($c['id'], $enUso, true) || ($c['name'] === $nombre && in_array($proyecto, array_column($c['shared'] ?? [], 'projectId'), true)))));
    $header = $headers === []
        ? api($http, 'POST', 'credentials', ['name' => $nombre, 'type' => 'httpHeaderAuth', 'projectId' => $proyecto,
            'data' => ['name' => 'Authorization', 'value' => 'Bearer '.$token]])
        : unico($headers, 'la credencial Header Auth de Petdiatría');

    foreach ($archivo['nodes'] as &$nodo) {
        if (in_array($nodo['type'], ['n8n-nodes-base.telegramTrigger', 'n8n-nodes-base.telegram'], true)) {
            $nodo['credentials']['telegramApi'] = array_intersect_key($telegram, array_flip(['id', 'name']));
        } elseif ($nodo['type'] === 'n8n-nodes-base.httpRequest') {
            $nodo['credentials']['httpHeaderAuth'] = array_intersect_key($header, array_flip(['id', 'name']));
        } elseif ($nodo['type'] === 'n8n-nodes-base.dataTable') {
            $nodo['parameters']['dataTableId'] = ['__rl' => true, 'mode' => 'id', 'value' => $tabla['id']];
        }
    }
    unset($nodo);

    $payload = array_intersect_key($archivo, array_flip(['name', 'nodes', 'connections', 'settings']));
    $payload['pinData'] = new stdClass;
    $guardado = api($http, 'PUT', $ruta, $payload, ['publishIfActive' => 'false']);
    echo "Tabla, credenciales y workflow guardados mediante la API oficial.\n";
    if (! in_array('--publicar', $argv, true)) {
        echo "No se cambió el webhook de Telegram. Usa --publicar para activar la versión preparada.\n";
        exit;
    }

    $anterior = $anteriores[0] ?? null;
    $rutaAnterior = $anterior ? 'workflows/'.rawurlencode($anterior['id']) : null;
    if ($rutaAnterior) {
        api($http, 'POST', $rutaAnterior.'/deactivate');
    }

    try {
        $version = $guardado['versionId'] ?? null;
        api($http, 'POST', $ruta.'/activate', $version ? ['versionId' => $version] : null);
        $confirmacion = api($http, 'GET', $ruta, query: ['excludePinnedData' => 'true']);
        if (! activo($confirmacion)) {
            throw new RuntimeException('n8n no confirmó la publicación.');
        }
    } catch (Throwable $e) {
        if ($rutaAnterior) {
            try {
                api($http, 'POST', $rutaAnterior.'/activate', ! empty($anterior['activeVersionId']) ? ['versionId' => $anterior['activeVersionId']] : null);
                fwrite(STDERR, "Se restauró el workflow anterior.\n");
            } catch (Throwable) {
                fwrite(STDERR, "No se pudo restaurar el workflow anterior. Revisa su estado en n8n.\n");
            }
        }
        throw $e;
    }
    echo "Workflow publicado. No se ejecutó ningún envío de prueba.\n";
} catch (RuntimeException $e) {
    fwrite(STDERR, $e instanceof GuzzleException
        ? "No se pudo establecer comunicación con la API local de n8n.\n"
        : $e->getMessage()."\n");
    exit(1);
} catch (Throwable) {
    fwrite(STDERR, "No se pudo completar la configuración. Verifica el acceso y los recursos de n8n.\n");
    exit(1);
}
