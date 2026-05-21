<?php

namespace Argos\Application\Services;

use Argos\Domain\Errors\ArgosAuthenticationError;
use Argos\Domain\Errors\ArgosError;
use Argos\Domain\Errors\ArgosRateLimitError;
use Argos\Ports\Outbound\TransportResponse;

/**
 * Translates raw TransportResponse into a parsed array, or throws the right
 * typed error. Centralises wire-format quirks (verdict-bearing 403 on ingest,
 * 401, 429, 5xx).
 */
class ResponseInterpreter
{
    /**
     * 403 on /ingest is the ML BLOCK verdict — surface its body so the
     * caller can normalise it as an Event.
     */
    public static function interpretIngest(TransportResponse $res): array
    {
        if ($res->isSuccess() || $res->status === 403) {
            return self::parse($res->body);
        }
        throw self::mapError($res);
    }

    public static function interpret(TransportResponse $res): array
    {
        if ($res->isSuccess()) return self::parse($res->body);
        throw self::mapError($res);
    }

    private static function parse(string $body): array
    {
        if ($body === '') return [];
        $decoded = json_decode($body, true);
        return is_array($decoded) ? $decoded : [];
    }

    private static function mapError(TransportResponse $res): ArgosError
    {
        $data = self::parse($res->body);
        $message = $data['error'] ?? 'Request failed with status ' . $res->status;
        if (is_array($message)) $message = $message['message'] ?? json_encode($message);

        if ($res->status === 401) return new ArgosAuthenticationError($message);
        if ($res->status === 403) return new ArgosAuthenticationError($message);
        if ($res->status === 429) {
            $retryAfter = $res->retryAfterSecs !== null ? (int) $res->retryAfterSecs : null;
            return new ArgosRateLimitError($message, $retryAfter);
        }
        return new ArgosError($message);
    }
}
