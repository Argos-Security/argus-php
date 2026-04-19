<?php

namespace Argus\Models;

use Argus\Models\Decision;

class ArgusEvent
{
    public string $id;
    public ?string $sessionId;
    public ?string $environmentId;
    public ?string $time;
    public array $payload;
    public ?Decision $decision;
    public ?string $signal;
    public ?float $anomalyScore;

    public function __construct(
        string $id,
        ?string $sessionId = null,
        ?string $environmentId = null,
        ?string $time = null,
        array $payload = [],
        ?Decision $decision = null,
        ?string $signal = null,
        ?float $anomalyScore = null
    ) {
        $this->id = $id;
        $this->sessionId = $sessionId;
        $this->environmentId = $environmentId;
        $this->time = $time;
        $this->payload = $payload;
        $this->decision = $decision;
        $this->signal = $signal;
        $this->anomalyScore = $anomalyScore;
    }

    public static function fromArray(array $data): self
    {
        $decision = null;
        if (isset($data['decision']) && is_array($data['decision'])) {
            $decision = Decision::fromArray($data['decision']);
        }

        return new self(
            id: $data['event_id'] ?? $data['id'] ?? '',
            sessionId: $data['session_id'] ?? null,
            environmentId: $data['environment_id'] ?? null,
            time: $data['time'] ?? null,
            payload: $data['payload'] ?? [],
            decision: $decision,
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
