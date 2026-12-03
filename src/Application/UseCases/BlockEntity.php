<?php

namespace Argos\Application\UseCases;

use Argos\Application\Services\ResponseInterpreter;
use Argos\Domain\Resilience\CircuitBreaker;
use Argos\Ports\Outbound\Transport;
use Argos\Ports\Outbound\TransportRequest;

class BlockEntity
{
    public function __construct(
        private readonly Transport      $transport,
        private readonly CircuitBreaker $breaker,
    ) {}

    public function blockIp(string $ip, string $envId, string $reason = ''): array
    {
        return $this->add('ip', $ip, $envId, $reason);
    }

    public function blockUser(string $userId, string $envId, string $reason = ''): array
    {
        return $this->add('user', $userId, $envId, $reason);
    }

    public function unblock(string $entryId): void
    {
        $res = $this->transport->send(new TransportRequest(
            method: 'DELETE', endpoint: '/api/v1/admin/blocklist/' . rawurlencode($entryId),
        ));
        if ($res->isSuccess()) $this->breaker->recordSuccess();
        ResponseInterpreter::interpret($res);
    }

    public function list(): array
    {
        $res = $this->transport->send(new TransportRequest(method: 'GET', endpoint: '/api/v1/admin/blocklist'));
        if ($res->isSuccess()) $this->breaker->recordSuccess();
        return ResponseInterpreter::interpret($res);
    }

    private function add(string $type, string $value, string $envId, string $reason): array
    {
        $data = ['type' => $type, 'value' => $value, 'environment_id' => $envId];
        if ($reason !== '') $data['reason'] = $reason;
        $res = $this->transport->send(new TransportRequest(
            method: 'POST', endpoint: '/api/v1/admin/blocklist', body: $data,
        ));
        if ($res->isSuccess()) $this->breaker->recordSuccess();
        return ResponseInterpreter::interpret($res);
    }
}
