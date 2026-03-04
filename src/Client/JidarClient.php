<?php

namespace Jidar\Client;

use Jidar\Models\Event;
use Jidar\Models\Decision;
use Jidar\Errors\JidarError;
use Jidar\Errors\JidarAuthenticationError;
use Jidar\Errors\JidarRateLimitError;
use Jidar\Errors\JidarCircuitOpenError;

class JidarClient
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
            throw new JidarCircuitOpenError();
        }

        $url = $this->config->baseUrl . '/api/v1/ingest';
        $data = [
            'payload' => (object) $payload,
            'metadata' => (object) ($metadata ?? []),
        ];

        $response = $this->makeRequest('POST', $url, $data);
        $this->recordSuccess();

        return Event::fromArray($response);
    }

    public function ingestBatch(array $payloads, ?array $metadata = null): array
    {
        if ($this->isCircuitOpen()) {
            throw new JidarCircuitOpenError();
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
            throw new JidarCircuitOpenError();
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

    public function isBlocked(string $ip): bool
    {
        if ($this->isCircuitOpen()) {
            return false;
        }

        $url = $this->config->baseUrl . '/api/v1/admin/blocklist/check?ip=' . urlencode($ip);

        try {
            $response = $this->makeRequest('GET', $url);
            $this->recordSuccess();
            return $response['blocked'] ?? false;
        } catch (JidarError $e) {
            $this->recordFailure();
            return false;
        }
    }

    public function healthCheck(): bool
    {
        $url = $this->config->baseUrl . '/health';

        try {
            $this->makeRequest('GET', $url);
            return true;
        } catch (JidarError $e) {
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
            'User-Agent: JidarPHP/1.0',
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
            throw new JidarError('cURL error: ' . $error);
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
                throw new JidarAuthenticationError($data['error'] ?? 'Authentication failed');
            case 429:
                $retryAfter = isset($data['retry_after']) ? (int)$data['retry_after'] : null;
                throw new JidarRateLimitError($data['error'] ?? 'Rate limit exceeded', $retryAfter);
            default:
                throw new JidarError($data['error'] ?? 'Request failed with status ' . $httpCode);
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
