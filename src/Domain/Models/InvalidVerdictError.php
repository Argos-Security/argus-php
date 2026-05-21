<?php

namespace Argos\Domain\Models;

class InvalidVerdictError extends \ValueError
{
    public function __construct(string $verdict)
    {
        parent::__construct("Invalid verdict '$verdict'. Must be one of: allow, block, pending");
    }
}
