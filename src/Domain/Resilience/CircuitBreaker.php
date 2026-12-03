<?php

namespace Argos\Domain\Resilience;

use Argos\Ports\Outbound\Clock;
use Argos\Ports\Outbound\SystemClock;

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
        private readonly ?Clock $clock = null,
    ) {}

    private function now(): float
    {
        return ($this->clock ?? new SystemClock())->now();
    }

    public function isOpen(): bool
    {
        if (!$this->circuitOpen) return false;
        if ($this->lastFailureTime !== null) {
            if (($this->now() - $this->lastFailureTime) > $this->timeout) {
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
        $this->lastFailureTime = $this->now();
        if ($this->failureCount >= $this->threshold) {
            $this->circuitOpen = true;
        }
    }

    public function getFailureCount(): int { return $this->failureCount; }
}
