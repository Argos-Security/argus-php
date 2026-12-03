<?php
/**
 * Hermetic Argos API double for PHP integration tests and the demo.
 *
 *   php -S 127.0.0.1:19000 scripts/mock_gateway.php
 *
 * Implements the gateway contract: strict v2 payload requires
 * event.type/method/path and actor.ip; a malicious body gets 403 + BLOCK.
 */

$port = $_SERVER['SERVER_PORT'] ?? '19000';
$path = parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH) ?: '/';
$method = strtoupper($_SERVER['REQUEST_METHOD'] ?? 'GET');
$body = file_get_contents('php://input') ?: '';
$envId = 'f5256970-7c07-78c5-3a85-203022e59a95';

$spec = json_encode([
    'openapi' => '3.0.0',
    'paths' => [
        '/' => ['get' => new stdClass()],
        '/api/todos' => [
            'get' => ['parameters' => [['in' => 'query', 'name' => 'cursor', 'required' => false]]],
            'post' => [
                'requestBody' => [
                    'content' => [
                        'application/json' => [
                            'schema' => [
                                'type' => 'object',
                                'required' => ['text'],
                                'properties' => ['text' => ['type' => 'string']],
                            ],
                        ],
                    ],
                ],
            ],
        ],
    ],
]);

function respond(int $status, array $payload, array $headers = []): void
{
    http_response_code($status);
    header('Content-Type: application/json');
    foreach ($headers as $k => $v) header("$k: $v");
    echo json_encode($payload);
}

function parseV2(array $payload): ?string
{
    if (!isset($payload['event']) || !is_array($payload['event'])) return 'event';
    foreach (['type', 'method', 'path'] as $field) {
        if (!isset($payload['event'][$field]) || !is_string($payload['event'][$field]) || trim($payload['event'][$field]) === '') {
            return 'event.' . $field;
        }
    }
    if (!isset($payload['actor']['ip']) || !is_string($payload['actor']['ip']) || trim($payload['actor']['ip']) === '') {
        return 'actor.ip';
    }
    return null;
}

if ($path === '/health' && $method === 'GET') {
    respond(200, ['status' => 'ok']);
    return;
}
if ($path === '/api/v1/me' && $method === 'GET') {
    respond(200, ['environment_id' => $envId]);
    return;
}
if ($path === '/api/v1/spec' && $method === 'GET') {
    respond(200, ['spec' => $spec]);
    return;
}
if ($path === '/api/v1/admin/blocklist/ip/check' && $method === 'GET') {
    respond(200, ['blocked' => false, 'reason' => '']);
    return;
}
if ($path === '/api/v1/admin/blocklist/user/check' && $method === 'GET') {
    respond(200, ['blocked' => false, 'reason' => '']);
    return;
}
if ($path === '/api/v1/admin/blocklist' && $method === 'GET') {
    respond(200, []);
    return;
}
if ($path === '/api/v1/admin/blocklist' && $method === 'POST') {
    $data = json_decode($body, true) ?: [];
    respond(200, [
        'id' => 'entry-1',
        'type' => $data['type'] ?? 'ip',
        'value' => $data['value'] ?? '',
        'reason' => $data['reason'] ?? '',
        'environment_id' => $data['environment_id'] ?? $envId,
        'blocked_at' => gmdate('c'),
        'expires_at' => null,
    ]);
    return;
}
if ($method === 'DELETE' && str_starts_with($path, '/api/v1/admin/blocklist/')) {
    respond(200, []);
    return;
}
if ($path === '/api/v1/ingest' && $method === 'POST') {
    $envelope = json_decode($body, true);
    if (!is_array($envelope) || !isset($envelope['payload']) || !is_array($envelope['payload'])) {
        respond(400, ['error' => 'payload is required']);
        return;
    }
    $missing = parseV2($envelope['payload']);
    if ($missing !== null) {
        respond(400, ['error' => $missing . ' is required']);
        return;
    }
    $malicious = stripos($body, '<script') !== false || stripos($body, 'drop table') !== false;
    if ($malicious) {
        respond(403, [
            'verdict' => 'BLOCK',
            'anomaly_score' => 0.99,
            'event_id' => 'evt-' . time(),
            'reason' => 'suspicious_payload',
        ], ['X-Argos-Verdict' => 'BLOCK']);
        return;
    }
    respond(200, [
        'verdict' => 'ALLOW',
        'anomaly_score' => 0.01,
        'event_id' => 'evt-' . time(),
        'reason' => 'clean',
    ]);
    return;
}
if ($path === '/api/v1/ingest/batch' && $method === 'POST') {
    $envelope = json_decode($body, true);
    $events = [];
    foreach (($envelope['events'] ?? []) as $i => $packet) {
        $missing = parseV2((array) ($packet['payload'] ?? []));
        if ($missing !== null) {
            respond(400, ['error' => $missing . " is required (events[$i])"]);
            return;
        }
        $blocked = stripos(json_encode($packet), '<script') !== false
            || stripos(json_encode($packet), 'drop table') !== false;
        $events[] = [
            'verdict' => $blocked ? 'BLOCK' : 'ALLOW',
            'anomaly_score' => $blocked ? 0.99 : 0.01,
            'event_id' => 'evt-batch-' . $i,
        ];
    }
    respond(200, ['events' => $events]);
    return;
}
if (preg_match('#^/api/v1/events/([^/]+)/decision$#', $path, $m) && $method === 'GET') {
    respond(200, ['verdict' => 'ALLOW', 'reason' => 'clean', 'event_id' => urldecode($m[1])]);
    return;
}

respond(404, ['error' => 'not_found', 'path' => $path]);
