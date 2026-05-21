<?php

namespace Argos\Domain\Models;

class BlocklistEntry
{
    public function __construct(
        public readonly string  $id,
        public readonly string  $type,
        public readonly string  $value,
        public readonly string  $reason = '',
        public readonly ?string $blockedAt = null,
        public readonly ?string $expiresAt = null,
        public readonly string  $environmentId = '',
    ) {}

    public function isIp(): bool   { return $this->type === 'ip'; }
    public function isUser(): bool { return $this->type === 'user'; }
}
