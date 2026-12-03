<?php

namespace Argos\Tests\Support;

use Argos\Ports\Outbound\SpecSource;

class FakeSpecSource implements SpecSource
{
    public int $calls = 0;

    public function __construct(private ?string $spec = null, private bool $throws = false) {}

    public function setFail(bool $throws): void { $this->throws = $throws; }

    public function fetch(): ?string
    {
        $this->calls++;
        if ($this->throws) {
            throw new \RuntimeException('spec source unavailable');
        }
        return $this->spec;
    }
}
