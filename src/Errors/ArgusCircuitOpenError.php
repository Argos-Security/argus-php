<?php

namespace Argus\Errors;

class ArgusCircuitOpenError extends JidarError
{
    public function __construct(string $message = 'Circuit breaker is open')
    {
        parent::__construct($message);
    }
}
