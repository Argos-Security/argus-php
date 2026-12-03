<?php

namespace Argos\Tests\Domain;

use Argos\Domain\Errors\ArgosValidationError;
use Argos\Domain\Events\EventNormalizer;
use PHPUnit\Framework\TestCase;

class EventNormalizerTest extends TestCase
{
    public function testFillsMetadataFromPayloadAndEnvironment(): void
    {
        $meta = EventNormalizer::normalize(
            ['actor' => ['ip' => '203.0.113.9', 'user_id' => 'u-1', 'ua' => 'curl/8']],
            null,
            'env-123'
        );
        $this->assertSame('env-123', $meta['env_id']);
        $this->assertSame('203.0.113.9', $meta['client_ip']);
        $this->assertSame('u-1', $meta['externalID']);
        $this->assertSame('curl/8', $meta['userAgent']);
    }

    public function testExplicitMetadataWins(): void
    {
        $meta = EventNormalizer::normalize(
            ['user_id' => 'payload-user', 'actor' => ['ip' => '1.1.1.1']],
            ['client_ip' => '198.51.100.7', 'externalID' => 'meta-user', 'env_id' => 'env-meta'],
            'env-default'
        );
        $this->assertSame('198.51.100.7', $meta['client_ip']);
        $this->assertSame('meta-user', $meta['externalID']);
        $this->assertSame('env-meta', $meta['env_id']);
    }

    public function testLegacyAliases(): void
    {
        $meta = EventNormalizer::normalize(
            [],
            ['ipAddress' => '192.0.2.4', 'external_id' => 'legacy', 'user_agent' => 'legacy-ua'],
            'env-1'
        );
        $this->assertSame('192.0.2.4', $meta['client_ip']);
        $this->assertArrayNotHasKey('externalID', $meta);
        $this->assertSame('legacy', $meta['external_id']);
        $this->assertSame('legacy-ua', $meta['userAgent']);
    }

    public function testAnonymousAndNoEnvironment(): void
    {
        $meta = EventNormalizer::normalize([], null, null);
        $this->assertSame('anonymous', $meta['externalID']);
        $this->assertArrayNotHasKey('env_id', $meta);
    }

    public function testFlatPayloadIsNormalisedToV2(): void
    {
        $payload = EventNormalizer::normalizePayload(
            ['event_type' => 'login', 'user_id' => 'u1', 'status' => 'success'],
            ['client_ip' => '203.0.113.5'],
            '2026-01-01T00:00:00Z'
        );

        $this->assertSame(2, $payload['schema_version']);
        $this->assertSame('login', $payload['event']['type']);
        $this->assertSame('POST', $payload['event']['method']);
        $this->assertSame('/', $payload['event']['path']);
        $this->assertSame('2026-01-01T00:00:00Z', $payload['event']['timestamp']);
        $this->assertSame('success', $payload['event']['status']);
        $this->assertSame('203.0.113.5', $payload['actor']['ip']);
        $this->assertSame('u1', $payload['actor']['user_id']);
        $this->assertSame('{}', $payload['data']['body']);
        $this->assertSame('json', $payload['data']['body_encoding']);
    }

    public function testFlatPayloadKeepsUnmappedFieldsInDataBody(): void
    {
        $payload = EventNormalizer::normalizePayload(
            ['event_type' => 'checkout', 'user_id' => 'u1', 'amount' => 42, 'currency' => 'EUR'],
            ['client_ip' => '203.0.113.5']
        );
        $this->assertSame(
            ['amount' => 42, 'currency' => 'EUR'],
            json_decode($payload['data']['body'], true)
        );
    }

    public function testScalarQueryIsPreservedRatherThanDropped(): void
    {
        $payload = EventNormalizer::normalizePayload(
            ['event_type' => 'search', 'query' => '<script>alert(1)</script>'],
            ['client_ip' => '203.0.113.5']
        );
        $body = json_decode($payload['data']['body'], true);
        $this->assertSame('<script>alert(1)</script>', $body['query']);
    }

    public function testV2PayloadIsValidatedAndActorIpFilledFromMetadata(): void
    {
        $payload = EventNormalizer::normalizePayload(
            [
                'event' => ['type' => 'http_request', 'method' => 'GET', 'path' => '/x'],
                'actor' => [],
            ],
            ['client_ip' => '198.51.100.7']
        );
        $this->assertSame('198.51.100.7', $payload['actor']['ip']);
        $this->assertSame(2, $payload['schema_version']);
    }

    public function testRejectsFlatEventWithoutIp(): void
    {
        $this->expectException(ArgosValidationError::class);
        $this->expectExceptionMessageMatches('/actor\.ip/');
        EventNormalizer::normalizePayload(['event_type' => 'login'], []);
    }

    public function testRejectsV2EventWithoutMethod(): void
    {
        $this->expectException(ArgosValidationError::class);
        $this->expectExceptionMessageMatches('/event\.method/');
        EventNormalizer::normalizePayload(
            ['event' => ['type' => 'http_request', 'path' => '/x'], 'actor' => ['ip' => '1.2.3.4']],
            []
        );
    }

    public function testRejectsV2EventWithoutType(): void
    {
        $this->expectException(ArgosValidationError::class);
        $this->expectExceptionMessageMatches('/event\.type/');
        EventNormalizer::normalizePayload(
            ['event' => ['method' => 'GET', 'path' => '/x'], 'actor' => ['ip' => '1.2.3.4']],
            []
        );
    }

    public function testRejectsV2EventWithoutActorIp(): void
    {
        $this->expectException(ArgosValidationError::class);
        $this->expectExceptionMessageMatches('/actor\.ip/');
        EventNormalizer::normalizePayload(
            ['event' => ['type' => 't', 'method' => 'GET', 'path' => '/'], 'actor' => []],
            []
        );
    }

    public function testDoesNotMutateCallerPayload(): void
    {
        $input = ['event_type' => 'login', 'user_id' => 'u1'];
        EventNormalizer::normalizePayload($input, ['client_ip' => '203.0.113.5']);
        $this->assertSame(['event_type' => 'login', 'user_id' => 'u1'], $input);
    }
}
