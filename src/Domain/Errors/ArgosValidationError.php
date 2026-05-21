<?php

namespace Argos\Domain\Errors;

class ArgosValidationError extends ArgosError
{
    public function __construct(string $message = 'Validation failed')
    {
        parent::__construct($message);
    }
}
