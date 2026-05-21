<?php

namespace Argos\Domain\Errors;

class ArgosTimeoutError extends ArgosError
{
    public function __construct(string $message = 'Request timeout')
    {
        parent::__construct($message);
    }
}
