<?php

namespace Argos\Core;

class CircuitBreaker
{
    private int $failureCount = 0;
    private ?float $lastFailureTime = null;
    private bool $circuitOpen = false;
    
    public function __construct(
        public readonly int $threshold = 5,
        public readonly int $timeout = 60
    ) {}
    
    public function isOpen(): bool
    {
        if (!$this->circuitOpen) {
            return false;
        }
        
        if ($this->lastFailureTime !== null) {
            $elapsed = (microtime(true) - $this->lastFailureTime);
            if ($elapsed > $this->timeout) {
                error_log('[Argos] Circuit breaker: attempting reset');
                $this->circuitOpen = false;
                $this->failureCount = 0;
                return false;
            }
        }
        
        return true;
    }
    
    public function recordSuccess(): void
    {
        $this->failureCount = 0;
        $this->circuitOpen = false;
    }
    
    public function recordFailure(): void
    {
        $this->failureCount++;
        $this->lastFailureTime = microtime(true);
        
        if ($this->failureCount >= $this->threshold) {
            $this->circuitOpen = true;
            error_log("[Argos] Circuit breaker opened after {$this->failureCount} failures");
        }
    }
    
    public function getFailureCount(): int
    {
        return $this->failureCount;
    }
}