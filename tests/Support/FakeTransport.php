<?php

namespace Argos\Tests\Support;

use Argos\Ports\Outbound\Transport;
use Argos\Ports\Outbound\TransportRequest;
use Argos\Ports\Outbound\TransportResponse;

/** In-memory transport implementing the outbound port. */
class FakeTransport implements Transport
{
    /** @var TransportRequest[] */
    public array $requests = [];

    /** @var callable(TransportRequest): TransportResponse */
    private $handler;

    public function __construct(?callable $handler = null)
    {
        $this->handler = $handler ?? fn () => new TransportResponse(200, '{}');
    }

    public function setHandler(callable $handler): void
    {
        $this->handler = $handler;
    }

    public function send(TransportRequest $request): TransportResponse
    {
        $this->requests[] = $request;
        return ($this->handler)($request);
    }

    public function lastRequest(): ?TransportRequest
    {
        return $this->requests === [] ? null : $this->requests[count($this->requests) - 1];
    }
}
