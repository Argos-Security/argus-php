<?php

namespace Argos\Domain\Models;

/**
 * Normalized verdict constants returned by the Argos gateway.
 */
class Verdict
{
    public const ALLOW   = 'ALLOW';
    public const BLOCK   = 'BLOCK';
    public const PENDING = 'PENDING';
    public const FLAG    = 'FLAG';

    /** Normalises an event hash to an upper-cased verdict string. */
    public static function normalize(?array $event): string
    {
        if (!$event) return '';
        $raw = $event['signal']
            ?? $event['verdict']
            ?? $event['Verdict']
            ?? ($event['decision']['verdict'] ?? null);
        return strtoupper((string)($raw ?? ''));
    }

    public static function isBlock(?string $raw): bool
    {
        return strtoupper((string)$raw) === self::BLOCK;
    }
}
