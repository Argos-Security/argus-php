<?php

namespace Argos\Application\UseCases;

use Argos\Application\Services\ResponseInterpreter;
use Argos\Domain\Models\Decision;
use Argos\Domain\Resilience\CircuitBreaker;
use Argos\Ports\Outbound\Transport;
use Argos\Ports\Outbound\TransportRequest;

class GetDecision
{
    public function __construct(
        private readonly Transport      $transport,
        private readonly CircuitBreaker $breaker,
    ) {}

    public function execute(string $eventId): Decision
    {
        $res = $this->transport->send(new TransportRequest(
            method: 'GET',
            endpoint: '/api/v1/events/' . urlencode($eventId) . '/decision',
        ));
        if ($res->isSuccess()) $this->breaker->recordSuccess();
        return Decision::fromArray(ResponseInterpreter::interpret($res));
    }
}
