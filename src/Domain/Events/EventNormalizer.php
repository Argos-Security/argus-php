<?php

namespace Argos\Domain\Events;

/**
 * Pure transformation: fills env_id / client_ip / externalID / userAgent
 * from the payload + a default environment_id.
 */
class EventNormalizer
{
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
}
