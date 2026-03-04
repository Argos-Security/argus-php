<?php

namespace Jidar\Errors;

use Exception;

class JidarError extends Exception
{
    public function __construct(string $message = 'Jidar error occurred', ?\Throwable $previous = null)
    {
        parent::__construct($message, 0, $previous);
    }
}
