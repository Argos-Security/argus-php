<?php

namespace Argos\Domain\Models;

class Event
{
    public function __construct(
        public readonly string  $id,
        public readonly ?string $eventId = null,
        public readonly ?string $sessionId = null,
        public readonly ?string $environmentId = null,
        public readonly ?string $time = null,
        public readonly array   $payload = [],
        public readonly ?array  $session = null,
        public readonly ?array  $environment = null,
        public readonly ?Decision $decision = null,
        public readonly ?string $signal = null,
        public readonly ?float  $anomalyScore = null,
    ) {}

    public static function fromArray(array $data): self
    {
        return new self(
            id:            $data['event_id'] ?? $data['id'] ?? '',
            eventId:       $data['event_id'] ?? null,
            sessionId:     $data['session_id'] ?? null,
            environmentId: $data['environment_id'] ?? null,
            time:          $data['time'] ?? null,
            payload:       $data['payload'] ?? [],
            session:       $data['session'] ?? null,
            environment:   $data['environment'] ?? null,
            decision:      isset($data['decision']) ? Decision::fromArray($data['decision']) : null,
            signal:        $data['verdict'] ?? $data['signal'] ?? null,
            anomalyScore:  isset($data['anomaly_score']) ? (float) $data['anomaly_score'] : null,
        );
    }

    public function isBlocked(): bool
    {
        return strtoupper((string)$this->signal) === 'BLOCK';
    }

    public function toArray(): array
    {
        return [
            'id'             => $this->id,
            'session_id'     => $this->sessionId,
            'environment_id' => $this->environmentId,
            'time'           => $this->time,
            'payload'        => $this->payload,
            'signal'         => $this->signal,
        ];
    }
}
