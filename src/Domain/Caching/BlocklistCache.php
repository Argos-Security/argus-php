<?php

namespace Argos\Domain\Caching;

use Argos\Ports\Outbound\Clock;
use Argos\Ports\Outbound\SystemClock;

/**
 * In-memory TTL cache of blocklist lookups. Time comes from a [[Clock]] so
 * tests can advance it without sleeping.
 */
class BlocklistCache
{
    /** @var array<string, array{data: array, expires_at: float}> */
    private array $cache = [];

    public function __construct(
        private readonly int $ttl = 60,
        private readonly ?Clock $clock = null,
    ) {}

    private function clock(): Clock
    {
        return $this->clock ?? new SystemClock();
    }

    public function get(string $key): ?array
    {
        if (!isset($this->cache[$key])) return null;
        if ($this->clock()->now() > $this->cache[$key]['expires_at']) {
            unset($this->cache[$key]);
            return null;
        }
        return $this->cache[$key]['data'];
    }

    public function set(string $key, array $data): void
    {
        $this->cache[$key] = [
            'data'       => $data,
            'expires_at' => $this->clock()->now() + $this->ttl,
        ];
    }

    public function clear(): void { $this->cache = []; }
}
