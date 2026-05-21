<?php

namespace Argos\Ports\Outbound;

/** I/O-agnostic request envelope. */
class TransportRequest
{
    public function __construct(
        public string  $method,
        public string  $endpoint,
        public ?array  $body = null,
        public array   $query = [],
        public array   $extraHeaders = [],
    ) {}
}
