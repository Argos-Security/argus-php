<?php

namespace Argos\Application\UseCases;

use Argos\Ports\Outbound\Transport;
use Argos\Ports\Outbound\TransportRequest;

class HealthCheck
{
    public function __construct(private readonly Transport $transport) {}

    public function execute(): bool
    {
        try {
            $res = $this->transport->send(new TransportRequest(method: 'GET', endpoint: '/health'));
            return $res->isSuccess();
        } catch (\Exception $e) {
            return false;
        }
    }
}
