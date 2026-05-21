<?php

namespace Argos\Domain\Models;

class BlockStatus
{
    public function __construct(
        public bool   $ipBlocked = false,
        public string $ipReason = '',
        public bool   $userBlocked = false,
        public string $userReason = '',
        public bool   $blocked = false,
        public string $blockReason = '',
    ) {}

    public function toArray(): array
    {
        return [
            'ip_blocked'   => $this->ipBlocked,
            'ip_reason'    => $this->ipReason,
            'user_blocked' => $this->userBlocked,
            'user_reason'  => $this->userReason,
            'blocked'      => $this->blocked,
            'block_reason' => $this->blockReason,
        ];
    }
}
