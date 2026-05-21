<?php

namespace Argos\Domain\Errors;

class ArgosRateLimitError extends ArgosError
{
    public ?int $retryAfter;

    public function __construct(string $message = 'Rate limit exceeded', ?int $retryAfter = null)
    {
        parent::__construct($message);
        $this->retryAfter = $retryAfter;
    }
}
