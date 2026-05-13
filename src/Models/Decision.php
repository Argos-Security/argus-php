<?php

namespace Argos\Models;

class Decision
{
    public function __construct(
        public readonly string $verdict,
        public readonly string $reason = '',
        public readonly ?string $eventId = null,
        public readonly ?string $sessionId = null
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            verdict: strtolower($data['verdict'] ?? 'allow'),
            reason: $data['reason'] ?? '',
            eventId: $data['event_id'] ?? null,
            sessionId: $data['session_id'] ?? null
        );
    }

    public function isAllowed(): bool
    {
        return $this->verdict === 'allow';
    }

    public function isBlocked(): bool
    {
        return $this->verdict === 'block';
    }

    public function isPending(): bool
    {
        return $this->verdict === 'pending';
    }
}

class InvalidVerdictError extends \ValueError
{
    public function __construct(string $verdict)
    {
        parent::__construct("Invalid verdict '$verdict'. Must be one of: allow, block, pending");
    }
}