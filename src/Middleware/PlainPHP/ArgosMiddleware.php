<?php

namespace Argos\Middleware\PlainPHP;

use Argos\Client\ArgosClient;
use Argos\Errors\ArgosCircuitOpenError;
use Argos\Errors\ArgosError;

class ArgosMiddleware
{
    private ArgosClient $client;
    private array $config;

    public function __construct(ArgosClient $client, array $config = [])
    {
        $this->client = $client;
        $this->config = array_merge([
            'mode' => 'sync',
            'exclude_paths' => ['/health', '/api/health'],
            'include_headers' => true,
            'include_body' => true,
            'identity_header' => 'x-user-id',
            'blocklist_check' => true,
        ], $config);
    }

    public function run(callable $next): void
    {
        $request = $this->getCurrentRequest();

        if ($this->shouldSkip($request)) {
            $next();
            return;
        }

        $ip = $this->getClientIp($request);
        $userId = $this->getUserId($request);

        if ($this->config['blocklist_check']) {
            $ipResult = $this->client->isBlocked($ip);
            if ($ipResult['blocked']) {
                $this->blockedResponse($ipResult['reason']);
                return;
            }

            if ($userId !== null && $userId !== '') {
                $userResult = $this->client->isUserBlocked($userId);
                if ($userResult['blocked']) {
                    $this->blockedResponse($userResult['reason']);
                    return;
                }
            }
        }

        $payload = $this->buildPayload($request);

        if ($this->config['mode'] === 'async') {
            $this->client->queueEvent($payload, $this->buildMetadata($request, $ip));
            $next();
            return;
        }

        try {
            $event = $this->client->ingest($payload, $this->buildMetadata($request, $ip));
            
            // Use signal from ingest response directly
            $signal = $event->signal ?? 'ALLOW';
            $verdict = strtoupper($signal) === 'BLOCK' ? 'block' : 'allow';
            $reason = $event->anomalyScore !== null ? 'anomaly_score=' . $event->anomalyScore : 'ingest_response';

            $this->setVerdictHeaders($verdict, $reason);

            if ($verdict === 'block') {
                $this->blockedResponse($reason);
                return;
            }

            $next();
        } catch (ArgosCircuitOpenError $e) {
            // Circuit is open — let the request through.
            $next();
        } catch (ArgosError $e) {
            // Any other SDK error (network, auth, etc.) — fail open. The host
            // app must never go down because Argos is unreachable.
            error_log('[Argos-SDK] ingest failed, allowing request: ' . $e->getMessage());
            $next();
        } catch (\Throwable $e) {
            // Catch-all for truly unexpected errors. Still fail open.
            error_log('[Argos-SDK] unexpected error in middleware: ' . $e->getMessage());
            $next();
        }
    }

    private function getCurrentRequest(): array
    {
        // For JSON bodies, $_POST is empty — fall back to raw php://input.
        $body = $_POST;
        if (empty($body)) {
            $raw = @file_get_contents('php://input');
            if ($raw !== false && $raw !== '') {
                $decoded = json_decode($raw, true);
                $body = is_array($decoded) ? $decoded : ['_raw' => $raw];
            }
        }

        return [
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'GET',
            'path' => parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH),
            'url' => ($_SERVER['REQUEST_SCHEME'] ?? 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'),
            'ip' => $this->getClientIpFromServer(),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'body' => $body,
            'headers' => getallheaders() ?: [],
        ];
    }

    private function getClientIp(array $request): string
    {
        return $request['ip'];
    }

    private function getUserId(array $request): ?string
    {
        $identityHeader = $this->config['identity_header'];
        $headers = $request['headers'] ?? [];
        
        if (!empty($headers[$identityHeader])) {
            return $headers[$identityHeader];
        }
        
        foreach (['x-user-id', 'x-auth-user-id', 'remote-user'] as $header) {
            if (!empty($headers[$header])) {
                return $headers[$header];
            }
        }
        
        return null;
    }

    private function getClientIpFromServer(): string
    {
        $directIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $xForwardedFor = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null;
        $xRealIp = $_SERVER['HTTP_X_REAL_IP'] ?? null;

        return \Argos\Client\IpUtils::extractClientIp(
            $directIp,
            $xForwardedFor,
            $xRealIp,
            $this->client->getConfig()->trustedProxies ?? []
        );
    }

    private function shouldSkip(array $request): bool
    {
        $path = $request['path'];
        foreach ($this->config['exclude_paths'] as $excluded) {
            if (fnmatch($excluded, $path)) {
                return true;
            }
        }
        return false;
    }

    private function buildPayload(array $request): array
    {
        $body = $request['body'] ?? [];
        unset($body['password'], $body['token'], $body['secret']);

        // The backend expects data.headers and data.query to be JSON OBJECTS.
        // PHP encodes empty arrays as `[]`, which makes the backend reject the
        // request with 500 "failed to process event". Force stdClass for empty.
        $headers = $this->config['include_headers'] ? ($request['headers'] ?? []) : [];
        $query   = $this->getQueryData();
        if (empty($headers)) $headers = new \stdClass();
        if (empty($query))   $query   = new \stdClass();

        $payload = [
            'event' => [
                'type' => 'http_request',
                'method' => $request['method'],
                'path' => $request['path'],
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            ],
            'actor' => [
                'user_id' => $this->getUserId($request) ?: 'anonymous',
                'ip' => $request['ip'],
                'ua' => $request['user_agent'] ?: '',
            ],
            'data' => [
                'headers' => $headers,
                'query'   => $query,
                'content_length' => (int) ($request['headers']['Content-Length'] ?? 0),
                'is_ajax' => ($request['headers']['X-Requested-With'] ?? '') === 'XMLHttpRequest' || str_contains($request['headers']['Accept'] ?? '', 'application/json'),
            ],
        ];

        if ($this->config['include_body']) {
            // body is already a string when read from php://input (see
            // getCurrentRequest). If it's still a parsed array, re-encode.
            if (is_string($body)) {
                $payload['data']['body'] = $body;
            } else {
                $payload['data']['body'] = json_encode($body, JSON_UNESCAPED_SLASHES);
            }
        }

        return $payload;
    }

    private function getQueryData(): array
    {
        $query = [];
        parse_str($_SERVER['QUERY_STRING'] ?? '', $query);
        return $query;
    }

    private function buildMetadata(array $request, string $ip): array
    {
        $metadata = [
            'source' => 'middleware-plainphp-' . $this->config['mode'],
            'client_ip' => $ip,
            'schema_version' => '2',
        ];

        $identityHeader = $this->config['identity_header'];
        if (!empty($request['headers'][$identityHeader])) {
            $metadata['externalID'] = $request['headers'][$identityHeader];
        }

        return $metadata;
    }

    private function setVerdictHeaders(string $verdict, string $reason = ''): void
    {
        if (headers_sent()) return;
        header('X-Argos-Verdict: ' . $verdict);
        if ($reason) {
            header('X-Argos-Reason: ' . $reason);
        }
    }

    private function blockedResponse(?string $reason): void
    {
        http_response_code(403);
        if (!headers_sent()) header('Content-Type: application/json');
        echo json_encode([
            'error' => 'Access denied',
            'reason' => $reason,
        ]);
        exit;
    }
}
