<?php

namespace Argus\Errors;

class ArgusAuthenticationError extends JidarError
{
    public function __construct(string $message = 'Invalid API key')
    {
        parent::__construct($message);
    }
}
