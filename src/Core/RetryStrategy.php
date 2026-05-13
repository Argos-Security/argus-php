<?php

namespace Argos\Core;

enum RetryStrategy: string
{
    case NONE = 'none';
    case LINEAR = 'linear';
    case EXPONENTIAL = 'exponential';
}
