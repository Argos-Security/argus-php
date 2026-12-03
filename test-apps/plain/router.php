<?php
// Plain PHP + Argos smoke test.
// Run:  php -S 0.0.0.0:18401 router.php

require_once __DIR__ . '/vendor/autoload.php';

use Argos\Client\ArgosClient;
use Argos\Client\ArgosConfig;
use Argos\Middleware\PlainPHP\ArgosMiddleware;

$apiKey  = getenv('ARGOS_API_KEY') ?: 'argos_env_local_test';
$baseUrl = getenv('ARGOS_BASE_URL') ?: 'https://api.argossecops.com';
$client = new ArgosClient(new ArgosConfig(
    apiKey: $apiKey,
    baseUrl: $baseUrl,
    trustedProxies: ['127.0.0.1', '::1'],
));

$middleware = new ArgosMiddleware($client, [
    'mode' => 'sync',
    'blocklist_check' => false,
]);

// Tiny in-process state — persisted in a JSON file so the dev server can keep it
$stateFile = sys_get_temp_dir() . '/argos-test-plainphp.json';
$state = file_exists($stateFile)
    ? json_decode(file_get_contents($stateFile), true)
    : ['next' => 3, 'todos' => [
        ['id' => 1, 'text' => 'Learn PHP', 'completed' => false],
        ['id' => 2, 'text' => 'Integrate Argos', 'completed' => true],
    ]];

$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH);
$method = $_SERVER['REQUEST_METHOD'] ?? 'GET';

$middleware->run(function () use ($path, $method, &$state, $stateFile) {
    header('Content-Type: application/json');

    if ($method === 'GET' && $path === '/') {
        echo json_encode(['ok' => true, 'framework' => 'plain-php']);
        return;
    }
    if ($method === 'GET' && $path === '/api/todos') {
        echo json_encode($state['todos']);
        return;
    }
    if ($method === 'POST' && $path === '/api/todos') {
        $body = json_decode(file_get_contents('php://input'), true) ?? [];
        $todo = ['id' => $state['next']++, 'text' => $body['text'] ?? '', 'completed' => false];
        $state['todos'][] = $todo;
        file_put_contents($stateFile, json_encode($state));
        echo json_encode($todo);
        return;
    }
    http_response_code(404);
    echo json_encode(['error' => 'not_found']);
});
