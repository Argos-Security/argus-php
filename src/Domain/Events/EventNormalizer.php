<?php

namespace Argos\Domain\Events;

use Argos\Domain\Errors\ArgosValidationError;

/**
 * Pure transformation: fills env_id / client_ip / externalID / userAgent
 * from the payload + a default environment_id (metadata envelope), and
 * normalises the payload half into the v2 shape required by the ingestion
 * parser (`event.type`, `event.method`, `event.path`, `actor.ip`).
 */
class EventNormalizer
{
    /** Flat fields mapped into the v2 envelope. Anything left over is
     *  preserved inside data.body. */
    private const MAPPED_FLAT_KEYS = [
        'event_type', 'type', 'name', 'method', 'path', 'timestamp', 'event',
        'actor', 'user_id', 'ip_address', 'ip', 'user_agent', 'ua', 'session_id',
        'data', 'query', 'headers', 'body', 'body_encoding', 'performance',
        'schema_version', 'status',
    ];

    public static function normalize(
        array $payload,
        ?array $metadata,
        ?string $environmentId
    ): array {
        $m = $metadata ?? [];

        if ($environmentId && !isset($m['env_id'])) {
            $m['env_id'] = $environmentId;
        }

        if (!isset($m['client_ip'])) {
            if (isset($m['ipAddress'])) {
                $m['client_ip'] = $m['ipAddress'];
            } elseif (isset($payload['actor']['ip'])) {
                $m['client_ip'] = $payload['actor']['ip'];
            } elseif (isset($payload['ip_address'])) {
                $m['client_ip'] = $payload['ip_address'];
            }
        }

        if (!isset($m['externalID']) && !isset($m['external_id'])) {
            $m['externalID'] = $payload['user_id'] ?? $payload['actor']['user_id'] ?? 'anonymous';
        }

        if (!isset($m['userAgent'])) {
            if (isset($m['user_agent'])) {
                $m['userAgent'] = $m['user_agent'];
            } elseif (isset($payload['actor']['ua'])) {
                $m['userAgent'] = $payload['actor']['ua'];
            }
        }

        return $m;
    }

    /**
     * Convert a flat convenience event into the strict v2 payload, or validate
     * an already-v2 payload. Throws ArgosValidationError naming the missing
     * field; the real parser would answer 400 for the same input.
     */
    public static function normalizePayload(array $payload, array $metadata = [], ?string $now = null): array
    {
        $now ??= gmdate('Y-m-d\TH:i:s\Z');

        $looksV2 = (isset($payload['event']) && is_array($payload['event']))
            || (($payload['schema_version'] ?? null) === 2)
            || (($payload['schema_version'] ?? null) === '2');

        return $looksV2
            ? self::normalizeV2($payload, $metadata)
            : self::normalizeFlat($payload, $metadata, $now);
    }

    private static function normalizeV2(array $payload, array $metadata): array
    {
        if (!isset($payload['event']) || !is_array($payload['event'])) {
            throw self::invalid('event', 'must be an object');
        }

        $event = $payload['event'];
        $actor = (isset($payload['actor']) && is_array($payload['actor'])) ? $payload['actor'] : [];

        // Middlewares carry the client IP in metadata; fill it when the actor
        // object omitted it rather than rejecting an otherwise valid request.
        if (!self::nonEmpty($actor['ip'] ?? null) && self::nonEmpty($metadata['client_ip'] ?? null)) {
            $actor['ip'] = $metadata['client_ip'];
        }
        if (!self::nonEmpty($actor['user_id'] ?? null) && self::nonEmpty($metadata['externalID'] ?? null)) {
            $actor['user_id'] = $metadata['externalID'];
        }
        if (!self::nonEmpty($actor['ua'] ?? null) && self::nonEmpty($metadata['userAgent'] ?? null)) {
            $actor['ua'] = $metadata['userAgent'];
        }
        if (!self::nonEmpty($actor['session_id'] ?? null) && self::nonEmpty($metadata['sessionID'] ?? $metadata['session_id'] ?? null)) {
            $actor['session_id'] = $metadata['sessionID'] ?? $metadata['session_id'];
        }

        foreach (['type', 'method', 'path'] as $field) {
            if (!self::nonEmpty($event[$field] ?? null)) {
                throw self::invalid("event.$field");
            }
        }
        if (!self::nonEmpty($actor['ip'] ?? null)) {
            throw self::invalid('actor.ip');
        }

        $payload['schema_version'] = 2;
        $payload['event'] = $event;
        $payload['actor'] = $actor;
        $payload['data'] = self::normalizeData($payload['data'] ?? null, $metadata);

        return $payload;
    }

    private static function normalizeFlat(array $payload, array $metadata, string $now): array
    {
        $actorSource = (isset($payload['actor']) && is_array($payload['actor'])) ? $payload['actor'] : [];

        $ip = self::firstString(
            $actorSource['ip'] ?? null,
            $payload['ip_address'] ?? null,
            $payload['ip'] ?? null,
            $metadata['client_ip'] ?? null,
            $metadata['ipAddress'] ?? null
        );
        if ($ip === null) {
            throw self::invalid(
                'actor.ip',
                'flat events need an IP — pass metadata.client_ip, payload.ip_address or actor.ip'
            );
        }

        $event = [
            'type'   => self::firstString(
                $payload['event_type'] ?? null,
                $payload['type'] ?? null,
                $payload['name'] ?? null
            ) ?? 'custom',
            'method' => self::firstString($payload['method'] ?? null) ?? 'POST',
            'path'   => self::firstString($payload['path'] ?? null) ?? '/',
            'timestamp' => self::firstString($payload['timestamp'] ?? null) ?? $now,
        ];
        if (isset($payload['status']) && is_string($payload['status'])) {
            $event['status'] = $payload['status'];
        }

        $actor = [
            'ip'      => $ip,
            'user_id' => self::firstString(
                $payload['user_id'] ?? null,
                $actorSource['user_id'] ?? null,
                $metadata['externalID'] ?? null,
                $metadata['external_id'] ?? null
            ) ?? 'anonymous',
            'ua'      => self::firstString(
                $payload['user_agent'] ?? null,
                $payload['ua'] ?? null,
                $actorSource['ua'] ?? null,
                $metadata['userAgent'] ?? null,
                $metadata['user_agent'] ?? null
            ) ?? '',
        ];

        $sessionId = self::firstString(
            $payload['session_id'] ?? null,
            $actorSource['session_id'] ?? null,
            $metadata['sessionID'] ?? null,
            $metadata['session_id'] ?? null
        );
        if ($sessionId !== null) {
            $actor['session_id'] = $sessionId;
        }

        $result = [
            'schema_version' => 2,
            'event'          => $event,
            'actor'          => $actor,
            'data'           => self::normalizeData($payload['data'] ?? null, $metadata, $payload),
        ];
        if (isset($payload['performance']) && is_array($payload['performance'])) {
            $result['performance'] = $payload['performance'];
        }

        return $result;
    }

    private static function normalizeData($raw, array $metadata, ?array $flat = null): array
    {
        $source = is_array($raw) ? $raw : [];

        $query   = (isset($source['query']) && is_array($source['query'])) ? $source['query'] : [];
        $headers = (isset($source['headers']) && is_array($source['headers'])) ? $source['headers'] : [];

        if (isset($source['body']) && is_string($source['body'])) {
            $body = $source['body'];
        } elseif (array_key_exists('body', $source)) {
            $body = json_encode($source['body']);
        } elseif ($flat !== null) {
            $body = json_encode((object) self::residual($flat));
        } else {
            $body = '';
        }

        $data = [
            // Cast to objects so the JSON wire shape is `{}` (not `[]`) for
            // empty maps; the gateway expects JSON objects here.
            'query'         => (object) $query,
            'headers'       => (object) $headers,
            'body'          => $body,
            'body_encoding' => (isset($source['body_encoding']) && is_string($source['body_encoding']))
                ? $source['body_encoding']
                : 'json',
        ];
        $sessionId = $metadata['sessionID'] ?? $metadata['session_id'] ?? null;
        if (self::nonEmpty($sessionId)) {
            $data['session_id'] = $sessionId;
        }
        return $data;
    }

    private static function residual(array $flat): array
    {
        $out = [];
        foreach ($flat as $key => $value) {
            if (!in_array($key, self::MAPPED_FLAT_KEYS, true)) {
                $out[$key] = $value;
            }
        }
        foreach (['query', 'headers'] as $key) {
            if (isset($flat[$key]) && !is_array($flat[$key])) {
                $out[$key] = $flat[$key];
            }
        }
        return $out;
    }

    private static function invalid(string $field, ?string $hint = null): ArgosValidationError
    {
        $message = $hint ?? 'is required and must be a non-empty string';
        return new ArgosValidationError("Invalid event payload: $field $message");
    }

    private static function nonEmpty($value): bool
    {
        return is_string($value) && trim($value) !== '';
    }

    private static function firstString(...$values): ?string
    {
        foreach ($values as $value) {
            if (self::nonEmpty($value)) {
                return $value;
            }
        }
        return null;
    }
}
