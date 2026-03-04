<?php

namespace Jidar\Errors;

class JidarCircuitOpenError extends JidarError
{
    public function __construct(string $message = 'Circuit breaker is open')
    {
        parent::__construct($message);
    }
}
