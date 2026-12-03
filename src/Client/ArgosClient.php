<?php

namespace Argos\Client;

use Argos\Application\Services\SpecValidationService;
use Argos\Composition\ArgosClient as CompositionClient;
use Argos\Domain\Configuration\ArgosConfig as DomainConfig;
use Argos\Domain\Models\Decision;
use Argos\Domain\Models\Event;
use Argos\Ports\Outbound\Clock;
use Argos\Ports\Outbound\Diagnostics;
use Argos\Ports\Outbound\SpecSource;
use Argos\Ports\Outbound\Transport;

/**
 * Backwards-compat facade — delegates everything to `Argos\Composition\ArgosClient`.
 *
 * The historical entry point used by Laravel/WordPress/plain PHP test apps
 * is `Argos\Client\ArgosClient`. Keeping this stable means downstream
 * consumers don't need to update imports after the Hexagonal refactor.
 */
class ArgosClient
{
    private CompositionClient $inner;
    public ArgosConfig $config;

    public function __construct(
        ArgosConfig $config,
        ?Transport   $transport   = null,
        ?SpecSource  $specSource  = null,
        ?Clock       $clock       = null,
        ?Diagnostics $diagnostics = null,
    ) {
        $this->config = $config;
        $this->inner  = new CompositionClient(
            self::toDomain($config),
            $transport,
            $specSource,
            $clock,
            $diagnostics,
        );
    }

    public function getConfig(): ArgosConfig
    {
        // Keep the legacy facade in sync with env auto-detection performed by
        // the composition root.
        $env = $this->inner->getConfig()->environmentId;
        if ($env !== null && $env !== '') {
            $this->config->environmentId = $env;
        }
        return $this->config;
    }
    public function getSpecValidator(): SpecValidationService { return $this->inner->specValidator; }
    public function initialize(): bool { return $this->inner->initialize(); }

    public function ingest(array $payload, ?array $metadata = null): Event
    {
        return $this->inner->ingest($payload, $metadata);
    }
    public function ingestBatch(array $payloads, ?array $metadatas = null): array
    {
        return $this->inner->ingestBatch($payloads, $metadatas);
    }
    public function getDecision(string $eventId): Decision { return $this->inner->getDecision($eventId); }

    public function queueEvent(array $payload, ?array $metadata = null): void { $this->inner->queueEvent($payload, $metadata); }
    public function flushQueue(): array { return $this->inner->flushQueue(); }

    public function isBlocked(string $ip): array { return $this->inner->isBlocked($ip); }
    public function isUserBlocked(string $userId): array { return $this->inner->isUserBlocked($userId); }
    public function checkAccess(?string $ip = null, ?string $userId = null): array
    {
        return $this->inner->checkAccess($ip, $userId);
    }

    public function getBlocklist(): array { return $this->inner->getBlocklist(); }
    public function blockIP(string $ip, string $envId, string $reason = ''): array
    {
        return $this->inner->blockIP($ip, $envId, $reason);
    }
    public function blockUser(string $userId, string $envId, string $reason = ''): array
    {
        return $this->inner->blockUser($userId, $envId, $reason);
    }
    public function unblock(string $entryId): void { $this->inner->unblock($entryId); }

    public function healthCheck(): bool { return $this->inner->healthCheck(); }

    public function close(): void { $this->inner->close(); }

    /** Convert the legacy `Argos\Client\ArgosConfig` to the domain config. */
    private static function toDomain(ArgosConfig $c): DomainConfig
    {
        return new DomainConfig(
            apiKey:                  $c->apiKey,
            environmentId:           $c->environmentId,
            baseUrl:                 $c->baseUrl,
            timeout:                 $c->timeout,
            maxRetries:              $c->maxRetries,
            retryStrategy:           $c->retryStrategy,
            retryBaseDelay:          $c->retryBaseDelay,
            retryMaxDelay:           $c->retryMaxDelay,
            retryJitter:             $c->retryJitter,
            circuitBreakerThreshold: $c->circuitBreakerThreshold,
            circuitBreakerTimeout:   $c->circuitBreakerTimeout,
            maxQueueSize:            $c->maxQueueSize,
            flushInterval:           $c->flushInterval,
            batchSize:               $c->batchSize,
            blocklistCacheTTL:       $c->blocklistCacheTTL,
            debug:                   $c->debug,
            autoBlockOnBlock:        $c->autoBlockOnBlock,
            autoBlockTTL:            $c->autoBlockTTL,
            trustedProxies:          $c->trustedProxies,
            specCacheTTL:            $c->specCacheTTL,
        );
    }
}
