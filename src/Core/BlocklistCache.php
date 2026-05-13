<?php
/**
 * Argos Security SDK - Blocklist Cache
 */

namespace Argos\Core;

class BlocklistCache
{
    private array $cache = [];

    public function __construct(
        private readonly int $ttl = 60
    ) {}

    public function get(string $key): ?array
    {
        if (!isset($this->cache[$key])) {
            return null;
        }

        if (time() > $this->cache[$key]['expires_at']) {
            unset($this->cache[$key]);
            return null;
        }

        return $this->cache[$key]['data'];
    }

    public function set(string $key, array $data): void
    {
        $this->cache[$key] = [
            'data' => $data,
            'expires_at' => time() + $this->ttl,
        ];
    }

    public function clear(): void
    {
        $this->cache = [];
    }
}
