<?php

namespace Argos\Composition;

use Argos\Adapters\Http\CurlTransport;
use Argos\Adapters\Http\HttpSpecSource;
use Argos\Application\Services\SpecValidationService;
use Argos\Application\UseCases\BlockEntity;
use Argos\Application\UseCases\CheckAccess;
use Argos\Application\UseCases\DetectEnvironment;
use Argos\Application\UseCases\EventQueue;
use Argos\Application\UseCases\GetDecision;
use Argos\Application\UseCases\HealthCheck;
use Argos\Application\UseCases\IngestBatch;
use Argos\Application\UseCases\IngestEvent;
use Argos\Domain\Caching\BlocklistCache;
use Argos\Domain\Configuration\ArgosConfig;
use Argos\Domain\Models\BlockStatus;
use Argos\Domain\Models\Decision;
use Argos\Domain\Models\Event;
use Argos\Domain\Resilience\CircuitBreaker;
use Argos\Ports\Outbound\Clock;
use Argos\Ports\Outbound\Diagnostics;
use Argos\Ports\Outbound\ErrorLogDiagnostics;
use Argos\Ports\Outbound\SpecSource;
use Argos\Ports\Outbound\SystemClock;
use Argos\Ports\Outbound\Transport;

/**
 * Composition root + facade. Wires every domain piece + use case behind
 * a single, friendly Client surface.
 */
class ArgosClient
{
    public readonly SpecValidationService $specValidator;

    private readonly Transport          $transport;
    private readonly CircuitBreaker     $breaker;
    private readonly IngestEvent        $ingest;
    private readonly IngestBatch        $batch;
    private readonly CheckAccess        $checkAccess;
    private readonly BlockEntity        $block;
    private readonly GetDecision        $decision;
    private readonly DetectEnvironment  $detectEnv;
    private readonly HealthCheck        $health;
    private readonly EventQueue         $queue;

    public function __construct(
        public readonly ArgosConfig $config,
        ?Transport   $transport   = null,
        ?SpecSource  $specSource  = null,
        ?Clock       $clock       = null,
        ?Diagnostics $diagnostics = null,
    ) {
        $diag    = $diagnostics ?? new ErrorLogDiagnostics();
        $clock   = $clock       ?? new SystemClock();
        $this->breaker = new CircuitBreaker(
            threshold: $config->circuitBreakerThreshold,
            timeout:   $config->circuitBreakerTimeout,
            clock:     $clock,
        );
        $cache = new BlocklistCache($config->blocklistCacheTTL, $clock);

        $this->transport     = $transport  ?? new CurlTransport($config, $this->breaker);
        $this->specValidator = new SpecValidationService(
            source: $specSource ?? new HttpSpecSource($this->transport),
            ttl:    $config->specCacheTTL,
            clock:  $clock,
            diag:   $diag,
        );

        $this->block       = new BlockEntity($this->transport, $this->breaker);
        $this->ingest      = new IngestEvent($config, $this->transport, $this->specValidator, $cache, $this->breaker, $this->block, $diag);
        $this->batch       = new IngestBatch($config, $this->transport, $this->breaker, $this->block, $cache, $diag);
        $this->checkAccess = new CheckAccess($this->transport, $cache, $this->breaker);
        $this->decision    = new GetDecision($this->transport, $this->breaker);
        $this->detectEnv   = new DetectEnvironment($this->transport, $config, $diag);
        $this->health      = new HealthCheck($this->transport);
        $this->queue       = new EventQueue($config, $this->batch, $diag);

        // PHP is single-process and typically bootstraps per request. Detect
        // the environment eagerly (the header is required), but load the
        // OpenAPI document lazily on the first ingest that carries route
        // information; it is then cached for specCacheTTL seconds.
        $this->detectEnv->execute();

        register_shutdown_function([$this, 'close']);
    }

    public function getConfig(): ArgosConfig          { return $this->config; }
    public function getSpecValidator(): SpecValidationService { return $this->specValidator; }
    public function initialize(): bool                 { return $this->detectEnv->execute(); }

    public function ingest(array $payload, ?array $metadata = null): Event
    {
        return $this->ingest->execute($payload, $metadata);
    }
    public function ingestBatch(array $payloads, ?array $metadatas = null): array
    {
        return $this->batch->execute($payloads, $metadatas);
    }
    public function getDecision(string $eventId): Decision { return $this->decision->execute($eventId); }

    public function queueEvent(array $payload, ?array $metadata = null): void { $this->queue->enqueue($payload, $metadata); }
    public function flushQueue(): array { return $this->queue->flush(); }

    public function isBlocked(string $ip): array { return $this->checkAccess->isIpBlocked($ip); }
    public function isUserBlocked(string $userId): array { return $this->checkAccess->isUserBlocked($userId); }
    public function checkAccess(?string $ip = null, ?string $userId = null): array
    {
        return $this->checkAccess->checkAccess($ip, $userId)->toArray();
    }

    public function getBlocklist(): array { return $this->block->list(); }
    public function blockIP(string $ip, string $envId, string $reason = ''): array
    {
        return $this->block->blockIp($ip, $envId, $reason);
    }
    public function blockUser(string $userId, string $envId, string $reason = ''): array
    {
        return $this->block->blockUser($userId, $envId, $reason);
    }
    public function unblock(string $entryId): void { $this->block->unblock($entryId); }

    public function healthCheck(): bool { return $this->health->execute(); }

    public function close(): void { $this->queue->flush(); }
}
