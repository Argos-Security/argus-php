<?php

namespace Argos\Domain\Resilience;

class RetryConfig
{
    public function __construct(
        public readonly RetryStrategy $strategy = RetryStrategy::EXPONENTIAL,
        public readonly int $baseDelay = 500,
        public readonly int $maxDelay = 30000,
        public readonly bool $jitter = true,
        public readonly int $maxRetries = 3,
    ) {}
}
