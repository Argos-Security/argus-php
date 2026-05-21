<?php

namespace Argos\Ports\Outbound;

class TransportResponse
{
    public function __construct(
        public int    $status,
        public string $body,
        public ?float $retryAfterSecs = null,
    ) {}

    public function isSuccess(): bool { return $this->status >= 200 && $this->status < 300; }
}
