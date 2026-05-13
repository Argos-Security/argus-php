<?php

namespace Argos\Validation;

use Argos\Errors\ArgosValidationError;

class Validator
{
    public static function validateMetadata(array $metadata): void
    {
        $errors = [];

        // externalID is required
        $extId = $metadata['externalID'] ?? $metadata['external_id'] ?? null;
        if ($extId === null || $extId === '') {
            $errors[] = ['field' => 'externalID', 'message' => 'cannot be empty'];
        } elseif (strlen((string)$extId) > 512) {
            $errors[] = ['field' => 'externalID', 'message' => 'exceeds maximum length'];
        }

        // env_id
        $envId = $metadata['env_id'] ?? $metadata['environment_id'] ?? null;
        if ($envId !== null && !self::validateUUID((string)$envId)) {
            $errors[] = ['field' => 'env_id', 'message' => 'must be a valid UUID'];
        }

        // client_ip
        $clientIp = $metadata['client_ip'] ?? $metadata['ipAddress'] ?? null;
        if ($clientIp !== null && !self::validateIP((string)$clientIp)) {
            $errors[] = ['field' => 'client_ip', 'message' => 'invalid IP address format'];
        }

        // timestamp
        $timestamp = $metadata['timestamp'] ?? $metadata['time'] ?? null;
        if ($timestamp !== null && !self::validateRFC3339((string)$timestamp)) {
            $errors[] = ['field' => 'timestamp', 'message' => 'must be a valid RFC3339 datetime'];
        }

        // userAgent
        $ua = $metadata['userAgent'] ?? $metadata['user_agent'] ?? null;
        if ($ua !== null && strlen((string)$ua) > 1024) {
            $errors[] = ['field' => 'userAgent', 'message' => 'exceeds maximum length'];
        }

        // sessionID
        $sid = $metadata['sessionID'] ?? $metadata['session_id'] ?? null;
        if ($sid !== null && strlen((string)$sid) > 256) {
            $errors[] = ['field' => 'sessionID', 'message' => 'exceeds maximum length'];
        }

        if (!empty($errors)) {
            throw new ArgosValidationError('Validation failed: ' . json_encode($errors));
        }
    }

    private static function validateUUID(string $uuid): bool
    {
        if ($uuid === '') return true;
        return (bool)preg_match('/^[0-9a-fA-F]{8}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{4}-[0-9a-fA-F]{12}$/', $uuid);
    }

    private static function validateIP(string $ip): bool
    {
        if ($ip === '') return true;
        return filter_var($ip, FILTER_VALIDATE_IP) !== false;
    }

    private static function validateRFC3339(string $date): bool
    {
        if ($date === '') return true;
        $d = \DateTime::createFromFormat(\DateTime::RFC3339, $date);
        if (!$d) {
            // Try with fractional seconds
            $d = \DateTime::createFromFormat('Y-m-d\TH:i:s.uP', $date);
        }
        return $d && $d->format(\DateTime::RFC3339) === $date;
    }
}
