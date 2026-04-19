<?php

namespace Argus\Models;

class ArgusDecision
{
    public string $verdict;
    public ?string $reason;
    public ?string $eventId;
    public ?string $sessionId;

    public function __construct(
        string $verdict,
        ?string $reason = null,
        ?string $eventId = null,
        ?string $sessionId = null
    ) {
        $this->verdict = $verdict;
        $this->reason = $reason;
        $this->eventId = $eventId;
        $this->sessionId = $sessionId;
    }

    public static function fromArray(array $data): self
    {
        return new self(
            verdict: $data['verdict'] ?? 'allow',
            reason: $data['reason'] ?? null,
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
