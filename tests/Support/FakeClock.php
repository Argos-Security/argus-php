<?php

namespace Argos\Tests\Support;

use Argos\Ports\Outbound\Clock;

class FakeClock implements Clock
{
    public function __construct(private float $now = 1_700_000_000.0) {}

    public function now(): float { return $this->now; }

    public function advance(float $seconds): void { $this->now += $seconds; }

    public function set(float $seconds): void { $this->now = $seconds; }
}
