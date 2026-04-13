<?php

namespace Jidar\Middleware\PlainPHP;

use Jidar\Client\JidarClient;
use Jidar\Errors\JidarCircuitOpenError;

class JidarMiddleware
{
    private JidarClient $client;
    private array $config;

    public function __construct(JidarClient $client, array $config = [])
    {
        $this->client = $client;
        $this->config = array_merge([
            'mode' => 'sync',
            'exclude_paths' => ['/health', '/api/health'],
            'include_headers' => true,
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
            if ($userId !== null && $userId !== '') {
                $status = $this->client->checkAccess($ip, $userId);
                if ($status['blocked']) {
                    $this->blockedResponse($status['block_reason']);
                    return;
                }
            } else {
                $ipResult = $this->client->isBlocked($ip);
                if ($ipResult['blocked']) {
                    $this->blockedResponse($ipResult['reason']);
                    return;
                }
            }
        }

        $payload = $this->buildPayload($request);
        $metadata = $this->buildMetadata($request);

        if ($this->config['mode'] === 'async') {
            $this->client->queueEvent($payload, $metadata);
            $next();
            return;
        }

        try {
            $event = $this->client->ingest($payload, $metadata);
            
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
        } catch (JidarCircuitOpenError $e) {
            $next();
        }
    }

    private function getCurrentRequest(): array
    {
        return [
            'method' => $_SERVER['REQUEST_METHOD'] ?? 'GET',
            'path' => parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH),
            'url' => ($_SERVER['REQUEST_SCHEME'] ?? 'http') . '://' . ($_SERVER['HTTP_HOST'] ?? '') . ($_SERVER['REQUEST_URI'] ?? '/'),
            'ip' => $this->getClientIpFromServer(),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'body' => $_POST,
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
        $ipKeys = [
            'HTTP_CF_CONNECTING_IP',
            'HTTP_X_FORWARDED_FOR',
            'HTTP_X_REAL_IP',
            'HTTP_CLIENT_IP',
            'REMOTE_ADDR',
        ];

        foreach ($ipKeys as $key) {
            if (!empty($_SERVER[$key])) {
                $ip = $_SERVER[$key];
                if (strpos($ip, ',') !== false) {
                    $ip = trim(explode(',', $ip)[0]);
                }
                if (filter_var($ip, FILTER_VALIDATE_IP)) {
                    return $ip;
                }
            }
        }

        return '0.0.0.0';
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
        $body = $request['body'];
        unset($body['password'], $body['token'], $body['secret']);

        return [
            'method' => $request['method'],
            'path' => $request['path'],
            'url' => $request['url'],
            'ip' => $request['ip'],
            'user_agent' => $request['user_agent'],
            'body' => (object) $body,
        ];
    }

    private function buildMetadata(array $request): array
    {
        $metadata = [];

        if ($this->config['include_headers']) {
            $metadata['headers'] = $request['headers'];
        }

        $identityHeader = $this->config['identity_header'];
        if (!empty($request['headers'][$identityHeader])) {
            $metadata['identity_id'] = $request['headers'][$identityHeader];
        }

        return $metadata;
    }

    private function setVerdictHeaders(string $verdict, string $reason = ''): void
    {
        header('X-Jidar-Verdict: ' . $verdict);
        if ($reason) {
            header('X-Jidar-Reason: ' . $reason);
        }
    }

    private function blockedResponse(?string $reason): void
    {
        http_response_code(403);
        header('Content-Type: application/json');
        echo json_encode([
            'error' => 'Access denied',
            'reason' => $reason,
        ]);
        exit;
    }
}
