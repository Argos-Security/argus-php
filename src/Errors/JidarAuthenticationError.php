<?php

namespace Jidar\Errors;

class JidarAuthenticationError extends JidarError
{
    public function __construct(string $message = 'Invalid API key')
    {
        parent::__construct($message);
    }
}
