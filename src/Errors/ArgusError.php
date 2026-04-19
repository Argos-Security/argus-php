<?php

namespace Argus\Errors;

use Exception;

class ArgusError extends Exception
{
    public function __construct(string $message = 'Argus error occurred', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
