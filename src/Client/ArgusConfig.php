<?php

namespace Argus\Client;

class ArgusConfig
{
    public string $apiKey;
    public ?string $environmentId;
    public string $baseUrl;
    public int $timeout;
    public int $maxRetries;
    public int $retryBaseDelay;
    public int $retryMaxDelay;
    public int $circuitBreakerThreshold;
    public int $circuitBreakerTimeout;
    public int $maxQueueSize;
    public bool $debug;
    public bool $autoBlockOnBlock;
    public int $autoBlockTTL;
    public array $trustedProxies;

    public function __construct(
        string $apiKey,
        ?string $environmentId = null,
        string $baseUrl = 'http://localhost:7656',
        int $timeout = 30,
        int $maxRetries = 3,
        int $retryBaseDelay = 100,
        int $retryMaxDelay = 5000,
        int $circuitBreakerThreshold = 5,
        int $circuitBreakerTimeout = 60,
        int $maxQueueSize = 1000,
        bool $debug = false,
        bool $autoBlockOnBlock = false,
        int $autoBlockTTL = 3600
        array $trustedProxies = []
    ) {
        $this->apiKey = $apiKey;
        $this->environmentId = $environmentId;
        $this->baseUrl = $baseUrl;
        $this->timeout = $timeout;
        $this->maxRetries = $maxRetries;
        $this->retryBaseDelay = $retryBaseDelay;
        $this->retryMaxDelay = $retryMaxDelay;
        $this->circuitBreakerThreshold = $circuitBreakerThreshold;
        $this->circuitBreakerTimeout = $circuitBreakerTimeout;
        $this->maxQueueSize = $maxQueueSize;
        $this->debug = $debug;
        $this->autoBlockOnBlock = $autoBlockOnBlock;
        $this->autoBlockTTL = $autoBlockTTL;
        $this->trustedProxies = $trustedProxies;
    }
}
