<?php

namespace Argos\Core;

class RetryCalculator
{
    public function __construct(
        private readonly RetryConfig $config
    ) {}
    
    public function calculateDelay(int $attempt): int
    {
        $delay = match ($this->config->strategy) {
            RetryStrategy::LINEAR => $this->config->baseDelay * $attempt,
            RetryStrategy::EXPONENTIAL => $this->config->baseDelay * (2 ** ($attempt - 1)),
            default => $this->config->baseDelay,
        };
        
        $delay = min($delay, $this->config->maxDelay);
        
        if ($this->config->jitter) {
            $delay = (int) ($delay * (0.5 + (mt_rand() / mt_getrandmax()) * 0.5));
        }
        
        return $delay;
    }
}
