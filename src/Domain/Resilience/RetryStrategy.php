<?php

namespace Argos\Domain\Resilience;

enum RetryStrategy: string
{
    case NONE        = 'none';
    case LINEAR      = 'linear';
    case EXPONENTIAL = 'exponential';
}
