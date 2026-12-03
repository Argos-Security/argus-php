<?php

namespace Argos\Tests\Support;

use Argos\Ports\Outbound\Transport;
use Argos\Ports\Outbound\TransportRequest;
use Argos\Ports\Outbound\TransportResponse;

/**
 * Mirrors `services/ingestion/internal/domain/event.go::ParseEvent`.
 * It accepts nothing the real parser would reject (event.type/method/path,
 * actor.ip), answers 400 with a named error, and 403 + BLOCK for blocked
 * payloads.
 */
class StrictIngestService implements Transport
{
    /** @var TransportRequest[] */
    public array $requests = [];

    /** @var array<int, array> */
    public array $parsed = [];

    /** @var array<int, array{ip: string, reason: string}> */
    public array $blocks = [];

    private int $nextId = 1;

    /** @param string[] $blockFragments */
    public function __construct(private array $blockFragments = ['<script', 'drop table']) {}

    public function send(TransportRequest $request): TransportResponse
    {
        $this->requests[] = $request;
        // Round-trip through JSON so stdClass payloads become arrays, exactly
        // as the real service sees them after decoding the request body.
        $request = new TransportRequest(
            $request->method,
            $request->endpoint,
            json_decode(json_encode($request->body ?? []), true) ?: [],
            $request->query,
            $request->extraHeaders,
        );

        if ($request->method === 'POST' && $request->endpoint === '/api/v1/ingest') {
            return $this->ingestOne($request);
        }
        if ($request->method === 'POST' && $request->endpoint === '/api/v1/ingest/batch') {
            return $this->ingestBatch($request);
        }
        if ($request->method === 'POST' && $request->endpoint === '/api/v1/admin/blocklist') {
            $body = $request->body ?? [];
            $this->blocks[] = ['ip' => (string) ($body['value'] ?? ''), 'reason' => (string) ($body['reason'] ?? '')];
            return new TransportResponse(200, json_encode(['id' => 'entry-' . $this->nextId++] + $body));
        }
        return new TransportResponse(404, json_encode(['error' => 'unexpected endpoint ' . $request->endpoint]));
    }

    private function ingestOne(TransportRequest $request): TransportResponse
    {
        $envelope = $request->body ?? [];
        $payload = $envelope['payload'] ?? null;
        if (!is_array($payload)) {
            return $this->badRequest('payload');
        }

        try {
            $event = self::parse($payload);
        } catch (ParseException $e) {
            return $this->badRequest($e->field);
        }

        $this->parsed[] = $event;

        if ($this->isBlocked($event)) {
            return new TransportResponse(403, json_encode([
                'verdict' => 'BLOCK',
                'anomaly_score' => 0.99,
                'event_id' => 'evt-' . $this->nextId++,
                'reason' => 'suspicious_payload',
            ]));
        }

        return new TransportResponse(200, json_encode([
            'verdict' => 'ALLOW',
            'anomaly_score' => 0.01,
            'event_id' => 'evt-' . $this->nextId++,
            'reason' => 'clean',
        ]));
    }

    private function ingestBatch(TransportRequest $request): TransportResponse
    {
        $events = [];
        $packets = $request->body['events'] ?? [];
        foreach ($packets as $i => $packet) {
            $payload = is_array($packet) ? ($packet['payload'] ?? null) : null;
            try {
                $event = self::parse((array) $payload);
            } catch (ParseException $e) {
                return $this->badRequest($e->field . " (events[$i])");
            }
            $this->parsed[] = $event;
            $blocked = $this->isBlocked($event);
            $events[] = [
                'verdict' => $blocked ? 'BLOCK' : 'ALLOW',
                'anomaly_score' => $blocked ? 0.99 : 0.01,
                'event_id' => 'evt-' . $this->nextId++,
            ];
        }
        return new TransportResponse(200, json_encode(['events' => $events]));
    }

    /** @return array */
    public static function parse(array $payload): array
    {
        if (!isset($payload['event']) || !is_array($payload['event'])) {
            throw new ParseException('event');
        }
        if (!isset($payload['actor']) || !is_array($payload['actor'])) {
            throw new ParseException('actor');
        }
        foreach (['type', 'method', 'path'] as $field) {
            $value = $payload['event'][$field] ?? null;
            if (!is_string($value) || trim($value) === '') {
                throw new ParseException('event.' . $field);
            }
        }
        $ip = $payload['actor']['ip'] ?? null;
        if (!is_string($ip) || trim($ip) === '') {
            throw new ParseException('actor.ip');
        }
        return $payload;
    }

    private function isBlocked(array $event): bool
    {
        $haystack = strtolower(json_encode($event) ?: '');
        foreach ($this->blockFragments as $fragment) {
            if (str_contains($haystack, strtolower($fragment))) {
                return true;
            }
        }
        return false;
    }

    private function badRequest(string $field): TransportResponse
    {
        return new TransportResponse(400, json_encode(['error' => $field . ' is required']));
    }
}
