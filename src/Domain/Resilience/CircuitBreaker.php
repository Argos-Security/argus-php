<?php

namespace Argos\Domain\Resilience;

/**
 * Pure state machine: counts consecutive failures, opens after
 * `threshold` hits, auto-resets after `timeout`.
 */
class CircuitBreaker
{
    private int    $failureCount    = 0;
    private ?float $lastFailureTime = null;
    private bool   $circuitOpen     = false;

    public function __construct(
        public readonly int $threshold = 5,
        public readonly int $timeout = 60,
    ) {}

    public function isOpen(): bool
    {
        if (!$this->circuitOpen) return false;
        if ($this->lastFailureTime !== null) {
            if ((microtime(true) - $this->lastFailureTime) > $this->timeout) {
                $this->circuitOpen     = false;
                $this->failureCount    = 0;
                return false;
            }
        }
        return true;
    }

    public function recordSuccess(): void
    {
        $this->failureCount = 0;
        $this->circuitOpen  = false;
    }

    public function recordFailure(): void
    {
        $this->failureCount++;
        $this->lastFailureTime = microtime(true);
        if ($this->failureCount >= $this->threshold) {
            $this->circuitOpen = true;
        }
    }

    public function getFailureCount(): int { return $this->failureCount; }
}
