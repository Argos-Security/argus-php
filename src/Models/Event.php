<?php

namespace Jidar\Models;

use Jidar\Models\Decision;

class Event
{
    public string $id;
    public ?string $sessionId;
    public ?string $environmentId;
    public ?string $time;
    public array $payload;
    public ?Decision $decision;

    public function __construct(
        string $id,
        ?string $sessionId = null,
        ?string $environmentId = null,
        ?string $time = null,
        array $payload = [],
        ?Decision $decision = null
    ) {
        $this->id = $id;
        $this->sessionId = $sessionId;
        $this->environmentId = $environmentId;
        $this->time = $time;
        $this->payload = $payload;
        $this->decision = $decision;
    }

    public static function fromArray(array $data): self
    {
        $decision = null;
        if (isset($data['decision']) && is_array($data['decision'])) {
            $decision = Decision::fromArray($data['decision']);
        }

        return new self(
            id: $data['id'] ?? '',
            sessionId: $data['session_id'] ?? null,
            environmentId: $data['environment_id'] ?? null,
            time: $data['time'] ?? null,
            payload: $data['payload'] ?? [],
            decision: $decision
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
