<?php

namespace Argos\Application\UseCases;

use Argos\Application\Services\ResponseInterpreter;
use Argos\Domain\Caching\BlocklistCache;
use Argos\Domain\Models\BlockStatus;
use Argos\Domain\Resilience\CircuitBreaker;
use Argos\Ports\Outbound\Transport;
use Argos\Ports\Outbound\TransportRequest;

class CheckAccess
{
    public function __construct(
        private readonly Transport      $transport,
        private readonly BlocklistCache $cache,
        private readonly CircuitBreaker $breaker,
    ) {}

    public function isIpBlocked(string $ip): array
    {
        return $this->query("ip:$ip", '/api/v1/admin/blocklist/ip/check', ['ip' => $ip])
            ?: ['blocked' => false, 'ip' => $ip, 'reason' => ''];
    }

    public function isUserBlocked(string $userId): array
    {
        return $this->query("user:$userId", '/api/v1/admin/blocklist/user/check', ['user_id' => $userId])
            ?: ['blocked' => false, 'user_id' => $userId, 'reason' => ''];
    }

    public function checkAccess(?string $ip = null, ?string $userId = null): BlockStatus
    {
        $status = new BlockStatus();
        if ($ip !== null) {
            $r = $this->isIpBlocked($ip);
            if ($r['blocked']) {
                $status->ipBlocked   = true;
                $status->ipReason    = $r['reason'];
                $status->blocked     = true;
                $status->blockReason = $r['reason'];
            }
        }
        if ($userId !== null) {
            $r = $this->isUserBlocked($userId);
            if ($r['blocked']) {
                $status->userBlocked = true;
                $status->userReason  = $r['reason'];
                $status->blocked     = true;
                if ($status->blockReason === '') $status->blockReason = $r['reason'];
            }
        }
        return $status;
    }

    private function query(string $cacheKey, string $endpoint, array $query): ?array
    {
        $cached = $this->cache->get($cacheKey);
        if ($cached !== null) return $cached;
        if ($this->breaker->isOpen()) return ['blocked' => false, 'reason' => ''];

        try {
            $res = $this->transport->send(new TransportRequest(
                method: 'GET', endpoint: $endpoint, query: $query,
            ));
            if ($res->isSuccess()) $this->breaker->recordSuccess();
            $data = ResponseInterpreter::interpret($res);
            $result = [
                'blocked' => $data['blocked'] ?? false,
                'reason'  => $data['reason']  ?? '',
            ];
            $this->cache->set($cacheKey, $result);
            return $result;
        } catch (\Exception $e) {
            $this->breaker->recordFailure();
            return null;
        }
    }
}
