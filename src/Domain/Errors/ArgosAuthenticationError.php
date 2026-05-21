<?php

namespace Argos\Domain\Errors;

class ArgosAuthenticationError extends ArgosError
{
    public function __construct(string $message = 'Invalid API key')
    {
        parent::__construct($message);
    }
}
