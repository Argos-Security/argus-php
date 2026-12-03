<?php

namespace Argos\Domain\Validation;

use Argos\Domain\Errors\ArgosValidationError;

class MetadataValidator
{
    public static function validate(array $metadata): void
    {
        $errors = [];

        $extId = $metadata['externalID'] ?? $metadata['external_id'] ?? null;
        if ($extId === null || $extId === '') {
            $errors[] = ['field' => 'externalID', 'message' => 'cannot be empty'];
        } elseif (strlen((string)$extId) > 512) {
            $errors[] = ['field' => 'externalID', 'message' => 'exceeds maximum length'];
        }

        $envId = $metadata['env_id'] ?? $metadata['environment_id'] ?? null;
        if ($envId !== null && !self::isUUID((string)$envId)) {
            $errors[] = ['field' => 'env_id', 'message' => 'must be a valid UUID'];
        }

        $clientIp = $metadata['client_ip'] ?? $metadata['ipAddress'] ?? null;
        if ($clientIp !== null && !self::isIP((string)$clientIp)) {
            $errors[] = ['field' => 'client_ip', 'message' => 'invalid IP address format'];
        }

        $timestamp = $metadata['timestamp'] ?? $metadata['time'] ?? null;
        if ($timestamp !== null && !self::isRFC3339((string)$timestamp)) {
            $errors[] = ['field' => 'timestamp', 'message' => 'must be a valid RFC3339 datetime'];
        }

        $ua = $metadata['userAgent'] ?? $metadata['user_agent'] ?? null;
        if ($ua !== null && strlen((string)$ua) > 1024) {
            $errors[] = ['field' => 'userAgent', 'message' => 'exceeds maximum length'];
        }

        $sid = $metadata['sessionID'] ?? $metadata['session_id'] ?? null;
        if ($sid !== null && strlen((string)$sid) > 256) {
            $errors[] = ['field' => 'sessionID', 'message' => 'exceeds maximum length'];
        }

        if (!empty($errors)) {
            throw new ArgosValidationError('Validation failed: ' . json_encode($errors));
        }
    }

    private static function isUUID(string $u): bool
    {
        if ($u === '') return true;
        return (bool) preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $u);
    }

    private static function isIP(string $ip): bool
    {
        if ($ip === '') return true;
        return filter_var($ip, FILTER_VALIDATE_IP) !== false;
    }

    private static function isRFC3339(string $d): bool
    {
        if ($d === '') return true;
        // Accept a trailing Z or a numeric offset, with optional fractions.
        if (!preg_match('/^\d{4}-\d{2}-\d{2}T\d{2}:\d{2}:\d{2}(\.\d+)?(Z|[+-]\d{2}:\d{2})$/i', $d)) {
            return false;
        }
        try {
            new \DateTimeImmutable($d);
            return true;
        } catch (\Exception $e) {
            return false;
        }
    }
}
