<?php
/**
 * Minimal Plain-PHP demo protected by the Argos middleware.
 *
 *   ARGOS_API_KEY=... ARGOS_BASE_URL=http://127.0.0.1:19000 php -S 0.0.0.0:8003 test_server.php
 *
 * Endpoints:
 *   GET  /                     -> {"message": ...}
 *   GET  /api/todos            -> list
 *   POST /api/todos            -> echo the accepted body
 *   GET  /api/argos/spec-status-> validator state
 *   POST /api/argos/validate   -> run a local spec validation
 */

require_once __DIR__ . '/vendor/autoload.php';

use Argos\Client\ArgosClient;
use Argos\Client\ArgosConfig;
use Argos\Middleware\PlainPHP\ArgosMiddleware;

$apiKey  = getenv('ARGOS_API_KEY') ?: 'argos_env_local_demo';
$baseUrl = getenv('ARGOS_BASE_URL') ?: 'https://api.argossecops.com';

$client = new ArgosClient(new ArgosConfig(
    apiKey: $apiKey,
    baseUrl: $baseUrl,
    environmentId: getenv('ARGOS_ENVIRONMENT_ID') ?: null,
    trustedProxies: ['127.0.0.1', '::1'],
));

$middleware = new ArgosMiddleware($client, [
    'mode' => getenv('ARGOS_MODE') ?: 'sync',
    'exclude_paths' => ['/health', '/api/health', '/api/argos/*'],
    'blocklist_check' => true,
]);

$path   = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

if ($path === '/health') {
    header('Content-Type: application/json');
    echo json_encode(['status' => 'ok']);
    return;
}

if ($path === '/api/argos/spec-status' && $method === 'GET') {
    $validator = $client->getSpecValidator();
    // Demo endpoint: force the lazy load so the status is meaningful.
    $validator->initialize();
    header('Content-Type: application/json');
    echo json_encode([
        'loaded'     => $validator->isLoaded(),
        'last_fetch' => $validator->lastFetch() > 0 ? gmdate('c', (int) $validator->lastFetch()) : null,
        'path_count' => $validator->pathCount(),
    ]);
    return;
}

if ($path === '/api/argos/validate' && $method === 'POST') {
    $input = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
    $result = $client->getSpecValidator()->validate(
        (string) ($input['method'] ?? 'GET'),
        (string) ($input['path'] ?? '/'),
        [],
        [],
        $input['body'] ?? null
    );
    header('Content-Type: application/json');
    echo json_encode($result ?? ['skipped' => true, 'reason' => 'spec not loaded']);
    return;
}

$middleware->run(function () use ($path, $method) {
    header('Content-Type: application/json');

    if ($path === '/') {
        echo json_encode(['message' => 'PHP with Argos middleware']);
        return;
    }
    if ($path === '/api/todos' && $method === 'GET') {
        echo json_encode([['id' => 1, 'text' => 'Learn PHP', 'completed' => false]]);
        return;
    }
    if ($path === '/api/todos' && $method === 'POST') {
        $body = json_decode(file_get_contents('php://input') ?: '{}', true) ?: [];
        echo json_encode(['id' => 2, 'text' => $body['text'] ?? '', 'completed' => false]);
        return;
    }

    http_response_code(404);
    echo json_encode(['error' => 'not_found']);
});
