<?php

namespace Argos\Client;

use Argos\Core\CircuitBreaker;
use Argos\Core\RetryConfig;
use Argos\Core\RetryCalculator;
use Argos\Core\RetryStrategy;
use Argos\Models\Event;
use Argos\Models\Decision;
use Argos\Errors\ArgosError;
use Argos\Errors\ArgosAuthenticationError;
use Argos\Errors\ArgosRateLimitError;
use Argos\Errors\ArgosCircuitOpenError;
use Argos\Errors\ArgosTimeoutError;
use Argos\Errors\ArgosValidationError;
use Argos\Validation\Validator;
use Argos\Validation\SpecValidator;

class ArgosClient
{
    private CircuitBreaker $circuitBreaker;
    private RetryCalculator $retryCalculator;
    private \Argos\Core\BlocklistCache $blocklistCache;
    private array $eventQueue = [];
    private SpecValidator $specValidator;

    public function __construct(
        private ArgosConfig $config,
        ?CircuitBreaker $circuitBreaker = null,
        ?RetryCalculator $retryCalculator = null
    ) {
        $this->circuitBreaker = $circuitBreaker ?? new CircuitBreaker(
            threshold: $config->circuitBreakerThreshold,
            timeout: $config->circuitBreakerTimeout
        );
        
        $this->retryCalculator = $retryCalculator ?? new RetryCalculator(new RetryConfig(
            strategy: RetryStrategy::from($config->retryStrategy),
            baseDelay: $config->retryBaseDelay,
            maxDelay: $config->retryMaxDelay,
            jitter: $config->retryJitter,
            maxRetries: $config->maxRetries
        ));

        $this->blocklistCache = new \Argos\Core\BlocklistCache($config->blocklistCacheTTL);
        $this->specValidator = new SpecValidator($config->baseUrl, $config->apiKey);

        // Best effort: flush on shutdown
        register_shutdown_function([$this, 'close']);
    }

    public function getConfig(): ArgosConfig
    {
        return $this->config;
    }

    public function getSpecValidator(): SpecValidator
    {
        return $this->specValidator;
    }

    public function initialize(): bool
    {
        $this->specValidator->initialize();

        if (!empty($this->config->environmentId)) {
            return true;
        }

        try {
            $response = $this->makeRequest('GET', $this->config->baseUrl . '/api/v1/me');
            if (!empty($response['environment_id'])) {
                $this->config->environmentId = $response['environment_id'];
                error_log('[Argos] Auto-detected environment ID: ' . $this->config->environmentId);
                return true;
            }
        } catch (\Exception $e) {
            error_log('[Argos] Failed to auto-detect environment ID: ' . $e->getMessage());
        }

        return false;
    }

    private function preparePacket(array $payload, ?array $metadata = null): array
    {
        $m = $metadata ?? [];
        
        // Normalize environment ID
        if ($this->config->environmentId && !isset($m['env_id'])) {
            $m['env_id'] = $this->config->environmentId;
        }

        // Normalize client IP
        if (!isset($m['client_ip'])) {
            if (isset($m['ipAddress'])) {
                $m['client_ip'] = $m['ipAddress'];
            } elseif (isset($payload['actor']['ip'])) {
                $m['client_ip'] = $payload['actor']['ip'];
            } elseif (isset($payload['ip_address'])) {
                $m['client_ip'] = $payload['ip_address'];
            }
        }

        // Normalize external ID
        if (!isset($m['externalID']) && !isset($m['external_id'])) {
            $userId = $payload['user_id'] ?? $payload['actor']['user_id'] ?? 'anonymous';
            $m['externalID'] = $userId;
        }

        // Normalize User Agent
        if (!isset($m['userAgent'])) {
            if (isset($m['user_agent'])) {
                $m['userAgent'] = $m['user_agent'];
            } elseif (isset($payload['actor']['ua'])) {
                $m['userAgent'] = $payload['actor']['ua'];
            }
        }

        $this->validateSpecLocally($payload, $m);

        return [
            'payload' => (object) $payload,
            'metadata' => (object) $m,
        ];
    }

    private function validateSpecLocally(array $payload, array &$metadata): void
    {
        if (!isset($this->specValidator)) {
            return;
        }

        $method = '';
        $path = '';
        $body = null;
        $headers = [];
        $query = [];

        if (isset($payload['event'])) {
            $e = (array) $payload['event'];
            $method = $e['method'] ?? '';
            $path = $e['path'] ?? '';
        }

        if (isset($payload['data'])) {
            $d = (array) $payload['data'];
            if (isset($d['headers'])) {
                $headers = (array) $d['headers'];
            }
            if (isset($d['query'])) {
                $query = (array) $d['query'];
            }
            if (isset($d['body'])) {
                $body = $d['body'];
            }
        }

        if (!empty($method) && !empty($path)) {
            $res = $this->specValidator->validate($method, $path, $headers, $query, $body);
            if ($res !== null) {
                $metadata['sdk_validation'] = json_encode($res);
                error_log(sprintf(
                    "[Argos-SDK] Event validated locally: valid=%s route_matched=%s",
                    $res['valid'] ? 'true' : 'false',
                    $res['route_matched'] ? 'true' : 'false'
                ));
            }
        }
    }

    public function ingest(array $payload, ?array $metadata = null): Event
    {
        if ($this->circuitBreaker->isOpen()) {
            throw new ArgosCircuitOpenError();
        }

        $packet = $this->preparePacket($payload, $metadata);
        
        // Validate metadata before sending
        Validator::validateMetadata((array)$packet['metadata']);

        $url = $this->config->baseUrl . '/api/v1/ingest';

        $response = $this->makeRequest('POST', $url, $packet);
        $this->circuitBreaker->recordSuccess();

        $eventData = $response;
        $eventData['payload'] = $payload; // Attach original payload
        $event = Event::fromArray($eventData);

        if ($this->config->autoBlockOnBlock && $event->signal === 'BLOCK') {
            $m = (array)$packet['metadata'];
            if (!empty($m['client_ip']) && !empty($m['env_id'])) {
                $this->blockIP($m['client_ip'], $m['env_id'], 'Auto-blocked: BLOCK verdict');
            }
        }

        return $event;
    }

    public function ingestBatch(array $payloads, ?array $metadatas = null): array
    {
        if ($this->circuitBreaker->isOpen()) {
            throw new ArgosCircuitOpenError();
        }

        $url = $this->config->baseUrl . '/api/v1/ingest/batch';
        
        $packets = array_map(function($p, $m) {
            return $this->preparePacket($p, $m);
        }, $payloads, $metadatas ?? array_fill(0, count($payloads), []));

        // Validate all metadata
        foreach ($packets as $packet) {
            Validator::validateMetadata((array)$packet['metadata']);
        }

        $data = [
            'events' => $packets,
        ];

        $response = $this->makeRequest('POST', $url, $data);
        $this->circuitBreaker->recordSuccess();

        $eventsData = $response['events'] ?? $response ?? [];
        return array_map(function($e, $p) {
            $e['payload'] = $p;
            return Event::fromArray($e);
        }, $eventsData, $payloads);
    }

    public function getDecision(string $eventId): Decision
    {
        if ($this->circuitBreaker->isOpen()) {
            throw new ArgosCircuitOpenError();
        }

        $url = $this->config->baseUrl . '/api/v1/events/' . urlencode($eventId) . '/decision';
        $response = $this->makeRequest('GET', $url);
        $this->circuitBreaker->recordSuccess();

        return Decision::fromArray($response);
    }

    public function queueEvent(array $payload, ?array $metadata = null): void
    {
        if (count($this->eventQueue) >= $this->config->maxQueueSize) {
            array_shift($this->eventQueue);
        }

        $this->eventQueue[] = [
            'payload' => $payload,
            'metadata' => $metadata ?? [],
        ];

        if (count($this->eventQueue) >= $this->config->batchSize) {
            $this->flushQueue();
        }
    }

    public function flushQueue(): array
    {
        if (empty($this->eventQueue)) {
            return [];
        }

        $batch = array_splice($this->eventQueue, 0, $this->config->batchSize);
        
        $payloads = array_map(fn($e) => $e['payload'], $batch);
        $metadatas = array_map(fn($e) => $e['metadata'], $batch);

        try {
            return $this->ingestBatch($payloads, $metadatas);
        } catch (\Exception $e) {
            error_log('[Argos] Batch flush failed: ' . $e->getMessage());
            // Put back in queue? For simplicity, we just log failure here as it's often a shutdown hook
            return [];
        }
    }

    public function isBlocked(string $ip): array
    {
        $cacheKey = 'ip:' . $ip;
        $cached = $this->blocklistCache->get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        if ($this->circuitBreaker->isOpen()) {
            return ['blocked' => false, 'ip' => $ip, 'reason' => ''];
        }

        $url = $this->config->baseUrl . '/api/v1/admin/blocklist/ip/check?ip=' . urlencode($ip);

        try {
            $response = $this->makeRequest('GET', $url);
            $this->circuitBreaker->recordSuccess();
            $result = [
                'blocked' => $response['blocked'] ?? false,
                'ip' => $ip,
                'reason' => $response['reason'] ?? ''
            ];
            $this->blocklistCache->set($cacheKey, $result);
            return $result;
        } catch (ArgosError $e) {
            $this->circuitBreaker->recordFailure();
            return ['blocked' => false, 'ip' => $ip, 'reason' => ''];
        }
    }

    public function isUserBlocked(string $userId): array
    {
        $cacheKey = 'user:' . $userId;
        $cached = $this->blocklistCache->get($cacheKey);
        if ($cached !== null) {
            return $cached;
        }

        if ($this->circuitBreaker->isOpen()) {
            return ['blocked' => false, 'user_id' => $userId, 'reason' => ''];
        }

        $url = $this->config->baseUrl . '/api/v1/admin/blocklist/user/check?user_id=' . urlencode($userId);

        try {
            $response = $this->makeRequest('GET', $url);
            $this->circuitBreaker->recordSuccess();
            $result = [
                'blocked' => $response['blocked'] ?? false,
                'user_id' => $userId,
                'reason' => $response['reason'] ?? ''
            ];
            $this->blocklistCache->set($cacheKey, $result);
            return $result;
        } catch (ArgosError $e) {
            $this->circuitBreaker->recordFailure();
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
            'block_reason' => '',
        ];

        if ($ip !== null) {
            $result = $this->isBlocked($ip);
            if ($result['blocked']) {
                $status['ip_blocked'] = true;
                $status['ip_reason'] = $result['reason'];
                $status['blocked'] = true;
                $status['block_reason'] = $result['reason'];
            }
        }

        if ($userId !== null) {
            $result = $this->isUserBlocked($userId);
            if ($result['blocked']) {
                $status['user_blocked'] = true;
                $status['user_reason'] = $result['reason'];
                $status['blocked'] = true;
                if ($status['block_reason'] === '') {
                    $status['block_reason'] = $result['reason'];
                }
            }
        }

        return $status;
    }

    public function getBlocklist(): array
    {
        $url = $this->config->baseUrl . '/api/v1/admin/blocklist';
        $response = $this->makeRequest('GET', $url);
        $this->circuitBreaker->recordSuccess();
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
        $this->circuitBreaker->recordSuccess();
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
        $this->circuitBreaker->recordSuccess();
        return $response;
    }

    public function unblock(string $entryId): void
    {
        $url = $this->config->baseUrl . '/api/v1/admin/blocklist/' . urlencode($entryId);
        $this->makeRequest('DELETE', $url);
        $this->circuitBreaker->recordSuccess();
    }

    public function healthCheck(): bool
    {
        $url = $this->config->baseUrl . '/health';

        try {
            $this->makeRequest('GET', $url);
            return true;
        } catch (ArgosError $e) {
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
            'User-Agent: Argos-PHP-SDK/1.0.0',
            'X-Argos-Schema-Version: 2',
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
            $this->circuitBreaker->recordFailure();
            throw new ArgosError('cURL error: ' . $error);
        }

        $responseData = json_decode($response, true) ?? [];

        return $this->handleResponse($httpCode, $responseData);
    }

    private function handleResponse(int $httpCode, array $data): array
    {
        if ($httpCode >= 200 && $httpCode < 300) {
            return $data;
        }

        $this->circuitBreaker->recordFailure();

        $message = $data['error'] ?? 'Request failed with status ' . $httpCode;
        if (is_array($message)) {
            $message = $message['message'] ?? json_encode($message);
        }

        switch ($httpCode) {
            case 401:
                throw new ArgosAuthenticationError($message);
            case 403:
                if (isset($data['event_id']) || isset($data['id'])) {
                    return $data;
                }
                throw new ArgosAuthenticationError($message);
            case 429:
                $retryAfter = isset($data['retry_after']) ? (int)$data['retry_after'] : null;
                throw new ArgosRateLimitError($message, $retryAfter);
            default:
                throw new ArgosError($message);
        }
    }
}