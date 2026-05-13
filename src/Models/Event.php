<?php

namespace Argos\Models;

class Event
{
    public function __construct(
        public readonly string $id,
        public readonly ?string $eventId = null,
        public readonly ?string $sessionId = null,
        public readonly ?string $environmentId = null,
        public readonly ?string $time = null,
        public readonly array $payload = [],
        public readonly ?array $session = null,
        public readonly ?array $environment = null,
        public readonly ?Decision $decision = null,
        public readonly ?string $signal = null,
        public readonly ?float $anomalyScore = null
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            id: $data['event_id'] ?? $data['id'] ?? '',
            eventId: $data['event_id'] ?? null,
            sessionId: $data['session_id'] ?? null,
            environmentId: $data['environment_id'] ?? null,
            time: $data['time'] ?? null,
            payload: $data['payload'] ?? [],
            session: $data['session'] ?? null,
            environment: $data['environment'] ?? null,
            decision: isset($data['decision']) ? Decision::fromArray($data['decision']) : null,
            signal: $data['verdict'] ?? $data['signal'] ?? null,
            anomalyScore: isset($data['anomaly_score']) ? (float) $data['anomaly_score'] : null
        );
    }

    public function toArray(): array
    {
        return [
            'id' => $this->id,
            'session_id' => $this->sessionId,
            'environment_id' => $this->environmentId,
            'time' => $this->time,
            'payload' => $this->payload,
        ];
    }
}

class Session
{
    public function __construct(
        public readonly string $id,
        public readonly string $identityId,
        public readonly string $environmentId,
        public readonly string $startedAt,
        public readonly ?string $endedAt = null,
        public readonly ?string $userAgent = null,
        public readonly ?string $ipAddress = null
    ) {}
}

class Investigation
{
    public function __construct(
        public readonly string $id,
        public readonly string $eventId,
        public readonly string $status,
        public readonly string $createdAt,
        public readonly ?array $findings = null
    ) {}
}

class BlocklistEntry
{
    public function __construct(
        public readonly string $id,
        public readonly string $type,
        public readonly string $value,
        public readonly string $reason = '',
        public readonly ?string $blockedAt = null,
        public readonly ?string $expiresAt = null,
        public readonly string $environmentId = ''
    ) {}

    public function isIp(): bool
    {
        return $this->type === 'ip';
    }

    public function isUser(): bool
    {
        return $this->type === 'user';
    }
}

class BlockStatus
{
    public function __construct(
        public readonly bool $ipBlocked = false,
        public readonly string $ipReason = '',
        public readonly bool $userBlocked = false,
        public readonly string $userReason = '',
        public readonly bool $blocked = false,
        public readonly string $blockReason = ''
    ) {}
}