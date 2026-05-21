<?php

namespace Argos\Domain\Errors;

use Exception;

class ArgosError extends Exception
{
    public function __construct(string $message = 'Argos error occurred', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
