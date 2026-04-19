<?php

namespace Argus\Client;

use Argus\Models\Event;
use Argus\Models\Decision;
use Argus\Errors\ArgusError;
use Argus\Errors\ArgusAuthenticationError;
use Argus\Errors\ArgusRateLimitError;
use Argus\Errors\ArgusCircuitOpenError;

class ArgusClient
{
    private Config $config;
    private array $eventQueue = [];
    private int $failureCount = 0;
    private bool $circuitOpen = false;
    private ?float $lastFailureTime = null;

    public function __construct(Config $config)
    {
        $this->config = $config;
    }

    public function ingest(array $payload, ?array $metadata = null): Event
    {
        if ($this->isCircuitOpen()) {
            throw new ArgusCircuitOpenError();
        }

        $url = $this->config->baseUrl . '/api/v1/ingest';
        $data = [
            'payload' => (object) $payload,
            'metadata' => (object) ($metadata ?? []),
        ];

        $response = $this->makeRequest('POST', $url, $data);
        $this->recordSuccess();

        $event = Event::fromArray($response);

        if ($this->config->autoBlockOnBlock && $event->decision !== null && $event->decision->verdict === 'BLOCK') {
            $clientIp = $metadata['client_ip'] ?? $payload['client_ip'] ?? null;
            if ($clientIp !== null && $this->config->environmentId !== null) {
                $reason = 'Auto-blocked by Argus SDK: BLOCK verdict received';
                if ($event->decision->reason !== '') {
                    $reason .= ' - ' . $event->decision->reason;
                }
                $this->blockIP($clientIp, $this->config->environmentId, $reason);
            }
        }

        return $event;
    }

    public function ingestBatch(array $payloads, ?array $metadata = null): array
    {
        if ($this->isCircuitOpen()) {
            throw new ArgusCircuitOpenError();
        }

        $url = $this->config->baseUrl . '/api/v1/ingest/batch';
        $data = [
            'payloads' => array_map(fn($p) => (object) $p, $payloads),
            'metadata' => (object) ($metadata ?? []),
        ];

        $response = $this->makeRequest('POST', $url, $data);
        $this->recordSuccess();

        return array_map(fn($e) => Event::fromArray($e), $response['events'] ?? []);
    }

    public function getDecision(string $eventId): Decision
    {
        if ($this->isCircuitOpen()) {
            throw new ArgusCircuitOpenError();
        }

        $url = $this->config->baseUrl . '/api/v1/events/' . urlencode($eventId) . '/decision';
        $response = $this->makeRequest('GET', $url);
        $this->recordSuccess();

        return Decision::fromArray($response);
    }

    public function queueEvent(array $payload, ?array $metadata = null): void
    {
        $event = [
            'payload' => $payload,
            'metadata' => $metadata ?? [],
            'queued_at' => time(),
        ];

        if (count($this->eventQueue) >= $this->config->maxQueueSize) {
            array_shift($this->eventQueue);
        }

        $this->eventQueue[] = $event;
    }

    public function flushQueue(): array
    {
        if (empty($this->eventQueue)) {
            return [];
        }

        $payloads = array_map(fn($e) => $e['payload'], $this->eventQueue);
        $metadatas = array_map(fn($e) => $e['metadata'], $this->eventQueue);

        $metadata = [];
        foreach ($metadatas as $m) {
            $metadata = array_merge($metadata, $m);
        }

        $events = $this->ingestBatch($payloads, $metadata);
        $this->eventQueue = [];

        return $events;
    }

    public function isBlocked(string $ip): array
    {
        if ($this->isCircuitOpen()) {
            return ['blocked' => false, 'ip' => $ip, 'reason' => ''];
        }

        $url = $this->config->baseUrl . '/api/v1/admin/blocklist/ip/check?ip=' . urlencode($ip);

        try {
            $response = $this->makeRequest('GET', $url);
            $this->recordSuccess();
            return [
                'blocked' => $response['blocked'] ?? false,
                'ip' => $ip,
                'reason' => $response['reason'] ?? ''
            ];
        } catch (ArgusError $e) {
            $this->recordFailure();
            return ['blocked' => false, 'ip' => $ip, 'reason' => ''];
        }
    }

    public function isUserBlocked(string $userId): array
    {
        if ($this->isCircuitOpen()) {
            return ['blocked' => false, 'user_id' => $userId, 'reason' => ''];
        }

        $url = $this->config->baseUrl . '/api/v1/admin/blocklist/user/check?user_id=' . urlencode($userId);

        try {
            $response = $this->makeRequest('GET', $url);
            $this->recordSuccess();
            return [
                'blocked' => $response['blocked'] ?? false,
                'user_id' => $userId,
                'reason' => $response['reason'] ?? ''
            ];
        } catch (ArgusError $e) {
            $this->recordFailure();
            return ['blocked' => false, 'user_id' => $userId, 'reason' => ''];
        }
    }

    public function checkAccess(?string $ip = null, ?string $userId = null): array
    {
        $status = [
            'ip_blocked' => false,
            'ip_reason' => '',
            'user_blocked' => false,
            'user_reason' => '',
            'blocked' => false,
            'block_reason' => ''
        ];

        if ($ip !== null && $ip !== '') {
            $ipResult = $this->isBlocked($ip);
            if ($ipResult['blocked']) {
                $status['ip_blocked'] = true;
                $status['ip_reason'] = $ipResult['reason'];
                $status['blocked'] = true;
                $status['block_reason'] = $ipResult['reason'];
            }
        }

        if ($userId !== null && $userId !== '') {
            $userResult = $this->isUserBlocked($userId);
            if ($userResult['blocked']) {
                $status['user_blocked'] = true;
                $status['user_reason'] = $userResult['reason'];
                $status['blocked'] = true;
                if ($status['block_reason'] === '') {
                    $status['block_reason'] = $userResult['reason'];
                } else {
                    $status['block_reason'] .= '; ' . $userResult['reason'];
                }
            }
        }

        return $status;
    }

    public function getBlocklist(): array
    {
        $url = $this->config->baseUrl . '/api/v1/admin/blocklist';
        $response = $this->makeRequest('GET', $url);
        $this->recordSuccess();
        return $response;
    }

    public function blockIP(string $ip, string $environmentId, string $reason = ''): array
    {
        $url = $this->config->baseUrl . '/api/v1/admin/blocklist';
        $data = [
            'type' => 'ip',
            'value' => $ip,
            'environment_id' => $environmentId,
        ];
        if ($reason !== '') {
            $data['reason'] = $reason;
        }

        $response = $this->makeRequest('POST', $url, $data);
        $this->recordSuccess();
        return $response;
    }

    public function blockUser(string $userId, string $environmentId, string $reason = ''): array
    {
        $url = $this->config->baseUrl . '/api/v1/admin/blocklist';
        $data = [
            'type' => 'user',
            'value' => $userId,
            'environment_id' => $environmentId,
        ];
        if ($reason !== '') {
            $data['reason'] = $reason;
        }

        $response = $this->makeRequest('POST', $url, $data);
        $this->recordSuccess();
        return $response;
    }

    public function unblock(string $entryId): void
    {
        $url = $this->config->baseUrl . '/api/v1/admin/blocklist/' . urlencode($entryId);
        $this->makeRequest('DELETE', $url);
        $this->recordSuccess();
    }

    public function healthCheck(): bool
    {
        $url = $this->config->baseUrl . '/health';

        try {
            $this->makeRequest('GET', $url);
            return true;
        } catch (ArgusError $e) {
            return false;
        }
    }

    public function close(): void
    {
        if (!empty($this->eventQueue)) {
            $this->flushQueue();
        }
    }

    private function makeRequest(string $method, string $url, ?array $data = null): array
    {
        $headers = [
            'Content-Type: application/json',
            'User-Agent: ArgusPHP/1.0',
        ];

        if (!empty($this->config->apiKey)) {
            $headers[] = 'X-API-Key: ' . $this->config->apiKey;
        }

        if (!empty($this->config->environmentId)) {
            $headers[] = 'X-Environment-ID: ' . $this->config->environmentId;
        }

        $ch = curl_init();

        curl_setopt($ch, CURLOPT_URL, $url);
        curl_setopt($ch, CURLOPT_CUSTOMREQUEST, $method);
        curl_setopt($ch, CURLOPT_RETURNTRANSFER, true);
        curl_setopt($ch, CURLOPT_TIMEOUT, $this->config->timeout);
        curl_setopt($ch, CURLOPT_HTTPHEADER, $headers);

        if ($data !== null) {
            curl_setopt($ch, CURLOPT_POSTFIELDS, json_encode($data));
        }

        $response = curl_exec($ch);
        $httpCode = curl_getinfo($ch, CURLINFO_HTTP_CODE);
        $error = curl_error($ch);

        curl_close($ch);

        if ($error) {
            $this->recordFailure();
            throw new ArgusError('cURL error: ' . $error);
        }

        $responseData = json_decode($response, true) ?? [];

        return $this->handleResponse($httpCode, $responseData);
    }

    private function handleResponse(int $httpCode, array $data): array
    {
        if ($httpCode >= 200 && $httpCode < 300) {
            return $data;
        }

        $this->recordFailure();

        switch ($httpCode) {
            case 401:
            case 403:
                throw new ArgusAuthenticationError($data['error'] ?? 'Authentication failed');
            case 429:
                $retryAfter = isset($data['retry_after']) ? (int)$data['retry_after'] : null;
                throw new ArgusRateLimitError($data['error'] ?? 'Rate limit exceeded', $retryAfter);
            default:
                throw new ArgusError($data['error'] ?? 'Request failed with status ' . $httpCode);
        }
    }

    private function isCircuitOpen(): bool
    {
        if (!$this->circuitOpen) {
            return false;
        }

        if (time() - $this->lastFailureTime > $this->config->circuitBreakerTimeout) {
            $this->circuitOpen = false;
            $this->failureCount = 0;
            return false;
        }

        return true;
    }

    private function recordSuccess(): void
    {
        $this->failureCount = 0;
        $this->circuitOpen = false;
    }

    private function recordFailure(): void
    {
        $this->failureCount++;
        $this->lastFailureTime = time();

        if ($this->failureCount >= $this->config->circuitBreakerThreshold) {
            $this->circuitOpen = true;
        }
    }

    public function getConfig(): Config
    {
        return $this->config;
    }
}
