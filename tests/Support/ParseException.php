<?php

namespace Argos\Tests\Support;

class ParseException extends \RuntimeException
{
    public function __construct(public readonly string $field)
    {
        parent::__construct($field . ' is required');
    }
}
