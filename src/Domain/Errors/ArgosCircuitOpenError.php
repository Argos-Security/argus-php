<?php

namespace Argos\Domain\Errors;

class ArgosCircuitOpenError extends ArgosError
{
    public function __construct(string $message = 'Circuit breaker is open')
    {
        parent::__construct($message);
    }
}
