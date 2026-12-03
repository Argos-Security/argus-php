<?php

namespace Argos\Client;

class ArgosConfig
{
    public string $apiKey;
    public ?string $environmentId;
    public string $baseUrl;
    public int $timeout;
    public int $maxRetries;
    public string $retryStrategy;
    public int $retryBaseDelay;
    public int $retryMaxDelay;
    public bool $retryJitter;
    public int $circuitBreakerThreshold;
    public int $circuitBreakerTimeout;
    public int $maxQueueSize;
    public int $flushInterval;
    public int $batchSize;
    public int $blocklistCacheTTL;
    public bool $debug;
    public bool $autoBlockOnBlock;
    public int $autoBlockTTL;
    public array $trustedProxies;
    public int $specCacheTTL;

    public function __construct(
        string $apiKey,
        ?string $environmentId = null,
        string $baseUrl = 'https://api.argossecops.com',
        int $timeout = 30,
        int $maxRetries = 3,
        string $retryStrategy = 'exponential',
        int $retryBaseDelay = 100,
        int $retryMaxDelay = 5000,
        bool $retryJitter = true,
        int $circuitBreakerThreshold = 5,
        int $circuitBreakerTimeout = 60,
        int $maxQueueSize = 1000,
        int $flushInterval = 5,
        int $batchSize = 50,
        int $blocklistCacheTTL = 60,
        bool $debug = false,
        bool $autoBlockOnBlock = false,
        int $autoBlockTTL = 3600,
        array $trustedProxies = [],
        int $specCacheTTL = 3600
    ) {
        $this->apiKey = $apiKey;
        $this->environmentId = $environmentId;
        $this->baseUrl = $baseUrl;
        $this->timeout = $timeout;
        $this->maxRetries = $maxRetries;
        $this->retryStrategy = $retryStrategy;
        $this->retryBaseDelay = $retryBaseDelay;
        $this->retryMaxDelay = $retryMaxDelay;
        $this->retryJitter = $retryJitter;
        $this->circuitBreakerThreshold = $circuitBreakerThreshold;
        $this->circuitBreakerTimeout = $circuitBreakerTimeout;
        $this->maxQueueSize = $maxQueueSize;
        $this->flushInterval = $flushInterval;
        $this->batchSize = $batchSize;
        $this->blocklistCacheTTL = $blocklistCacheTTL;
        $this->debug = $debug;
        $this->autoBlockOnBlock = $autoBlockOnBlock;
        $this->autoBlockTTL = $autoBlockTTL;
        $this->trustedProxies = $trustedProxies;
        $this->specCacheTTL = $specCacheTTL;
    }
}
