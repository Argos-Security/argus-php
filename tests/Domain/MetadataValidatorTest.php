<?php

namespace Argos\Tests\Domain;

use Argos\Domain\Errors\ArgosValidationError;
use Argos\Domain\Validation\MetadataValidator;
use PHPUnit\Framework\TestCase;

class MetadataValidatorTest extends TestCase
{
    private const UUID = 'f5256970-7c07-78c5-3a85-203022e59a95';

    public function testAcceptsValidMetadata(): void
    {
        MetadataValidator::validate([
            'externalID' => 'user-1',
            'env_id' => self::UUID,
            'client_ip' => '203.0.113.5',
            'timestamp' => '2026-01-01T00:00:00Z',
            'userAgent' => 'curl/8',
            'sessionID' => 'session-1',
        ]);
        $this->addToAssertionCount(1);
    }

    public function testRequiresExternalId(): void
    {
        $this->expectException(ArgosValidationError::class);
        $this->expectExceptionMessageMatches('/externalID/');
        MetadataValidator::validate([]);
    }

    public function testRejectsOverlongExternalId(): void
    {
        $this->expectException(ArgosValidationError::class);
        MetadataValidator::validate(['externalID' => str_repeat('x', 513)]);
    }

    public function testRejectsInvalidUuid(): void
    {
        $this->expectException(ArgosValidationError::class);
        $this->expectExceptionMessageMatches('/env_id/');
        MetadataValidator::validate(['externalID' => 'u', 'env_id' => 'env-1']);
    }

    public function testRejectsInvalidIp(): void
    {
        $this->expectException(ArgosValidationError::class);
        $this->expectExceptionMessageMatches('/client_ip/');
        MetadataValidator::validate(['externalID' => 'u', 'client_ip' => '127.0.0.999']);
    }

    public function testRejectsInvalidTimestamp(): void
    {
        $this->expectException(ArgosValidationError::class);
        $this->expectExceptionMessageMatches('/timestamp/');
        MetadataValidator::validate(['externalID' => 'u', 'timestamp' => '01/01/2026']);
    }

    public function testRejectsOverlongUserAgentAndSession(): void
    {
        $this->expectException(ArgosValidationError::class);
        MetadataValidator::validate(['externalID' => 'u', 'userAgent' => str_repeat('a', 1025)]);
    }

    public function testRejectsOverlongSessionId(): void
    {
        $this->expectException(ArgosValidationError::class);
        MetadataValidator::validate(['externalID' => 'u', 'sessionID' => str_repeat('a', 257)]);
    }

    public function testAcceptsLegacyAliases(): void
    {
        MetadataValidator::validate([
            'external_id' => 'legacy',
            'environment_id' => self::UUID,
            'ipAddress' => '203.0.113.5',
            'time' => '2026-01-01T00:00:00Z',
            'user_agent' => 'ua',
            'session_id' => 'sid',
        ]);
        $this->addToAssertionCount(1);
    }
}
