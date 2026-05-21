<?php

namespace Argos\Ports\Outbound;

/** Outbound port for time. Lets tests skip forward without sleeping. */
interface Clock
{
    public function now(): float;
}
