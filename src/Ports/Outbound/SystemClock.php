<?php

namespace Argos\Ports\Outbound;

class SystemClock implements Clock
{
    public function now(): float { return microtime(true); }
}
