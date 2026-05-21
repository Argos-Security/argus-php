<?php

namespace Argos\Domain\Configuration;

/**
 * SDK configuration. Pure data — no I/O.
 */
class ArgosConfig
{
    public function __construct(
        public string  $apiKey,
        public ?string $environmentId = null,
        public string  $baseUrl = 'https://api.argossecops.com',
        public int     $timeout = 30,
        public int     $maxRetries = 3,
        public string  $retryStrategy = 'exponential',
        public int     $retryBaseDelay = 100,
        public int     $retryMaxDelay = 5000,
        public bool    $retryJitter = true,
        public int     $circuitBreakerThreshold = 5,
        public int     $circuitBreakerTimeout = 60,
        public int     $maxQueueSize = 1000,
        public int     $flushInterval = 5,
        public int     $batchSize = 50,
        public int     $blocklistCacheTTL = 60,
        public bool    $debug = false,
        public bool    $autoBlockOnBlock = false,
        public int     $autoBlockTTL = 3600,
        public array   $trustedProxies = [],
        public int     $specCacheTTL = 3600,
    ) {}
}
