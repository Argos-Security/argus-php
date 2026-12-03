<?php

namespace Argos\Tests\Contract;

use Argos\Adapters\Http\CurlTransport;
use Argos\Application\Services\ResponseInterpreter;
use Argos\Client\ArgosClient;
use Argos\Client\ArgosConfig;
use Argos\Domain\Configuration\ArgosConfig as DomainConfig;
use Argos\Domain\Errors\ArgosError;
use Argos\Domain\Errors\ArgosValidationError;
use Argos\Domain\Resilience\CircuitBreaker;
use Argos\Ports\Outbound\TransportRequest;
use Argos\Ports\Outbound\TransportResponse;
use Argos\Tests\Support\FakeClock;
use Argos\Tests\Support\FakeSpecSource;
use Argos\Tests\Support\RecordingDiagnostics;
use Argos\Tests\Support\StrictIngestService;
use PHPUnit\Framework\TestCase;

class IngestContractTest extends TestCase
{
    private const ENV = 'f5256970-7c07-78c5-3a85-203022e59a95';

    private function client(StrictIngestService $service, bool $autoBlock = false): ArgosClient
    {
        return new ArgosClient(
            new ArgosConfig(apiKey: 'secret-key', environmentId: self::ENV, autoBlockOnBlock: $autoBlock),
            $service,
            new FakeSpecSource(null),
            new FakeClock(),
            new RecordingDiagnostics()
        );
    }

    public function testOutgoingRequestUsesXApiKeyAndXEnvironmentIdNotAuthorization(): void
    {
        $config = new DomainConfig(apiKey: 'secret-key', environmentId: self::ENV);
        $transport = new CurlTransport($config, new CircuitBreaker(5, 60, new FakeClock()));
        $headers = $transport->buildHeaders();

        $this->assertContains('X-API-Key: secret-key', $headers);
        $this->assertContains('X-Environment-ID: ' . self::ENV, $headers);
        $this->assertContains('Content-Type: application/json', $headers);
        foreach ($headers as $header) {
            $this->assertStringStartsNotWith('Authorization:', $header);
        }
    }

    public function testHeadersOmitEnvironmentWhenUnknown(): void
    {
        $config = new DomainConfig(apiKey: 'k');
        $headers = (new CurlTransport($config, new CircuitBreaker()))->buildHeaders();
        foreach ($headers as $header) {
            $this->assertStringStartsNotWith('X-Environment-ID:', $header);
        }
    }

    public function testStrictParserAcceptsOnlyV2(): void
    {
        StrictIngestService::parse([
            'event' => ['type' => 'http_request', 'method' => 'GET', 'path' => '/x'],
            'actor' => ['ip' => '203.0.113.5'],
        ]);
        $this->addToAssertionCount(1);

        $this->expectException(\Argos\Tests\Support\ParseException::class);
        StrictIngestService::parse(['event_type' => 'login', 'user_id' => 'u1']);
    }

    public function testStrictParserReturns400ForMissingMethod(): void
    {
        $service = new StrictIngestService();
        $res = $service->send(new TransportRequest('POST', '/api/v1/ingest', body: [
            'payload' => [
                'event' => ['type' => 'http_request', 'path' => '/'],
                'actor' => ['ip' => '203.0.113.5'],
            ],
            'metadata' => ['env_id' => self::ENV],
        ]));
        $this->assertSame(400, $res->status);
        $this->assertStringContainsString('event.method', $res->body);
    }

    public function testStrict400MapsToArgosError(): void
    {
        $res = new TransportResponse(400, '{"error":"event.method is required"}');
        $this->expectException(ArgosError::class);
        ResponseInterpreter::interpretIngest($res);
    }

    public function testFlatEventIsNormalisedForStrictParser(): void
    {
        $service = new StrictIngestService();
        $client = $this->client($service);

        $event = $client->ingest(
            ['event_type' => 'login', 'user_id' => 'user_123', 'status' => 'success'],
            ['client_ip' => '203.0.113.10']
        );

        $this->assertSame('ALLOW', $event->signal);
        $parsed = $service->parsed[0];
        $this->assertSame(2, $parsed['schema_version']);
        $this->assertSame('login', $parsed['event']['type']);
        $this->assertSame('POST', $parsed['event']['method']);
        $this->assertSame('/', $parsed['event']['path']);
        $this->assertSame('203.0.113.10', $parsed['actor']['ip']);
        $this->assertSame('user_123', $parsed['actor']['user_id']);
        $this->assertSame('{}', $parsed['data']['body']);
    }

    public function testUnmappedFlatFieldsSurviveInBody(): void
    {
        $service = new StrictIngestService();
        $client = $this->client($service);
        $client->ingest(['event_type' => 'checkout', 'amount' => 42, 'currency' => 'EUR'], ['client_ip' => '203.0.113.5']);
        $body = json_decode($service->parsed[0]['data']['body'], true);
        $this->assertSame(['amount' => 42, 'currency' => 'EUR'], $body);
    }

    public function testRejectsFlatEventWithoutIpBeforeNetwork(): void
    {
        $service = new StrictIngestService();
        $client = $this->client($service);
        try {
            $client->ingest(['event_type' => 'login', 'user_id' => 'u1']);
            $this->fail('expected ArgosValidationError');
        } catch (ArgosValidationError $e) {
            $this->assertStringContainsString('actor.ip', $e->getMessage());
        }
        $this->assertCount(0, $service->requests);
    }

    public function testRejectsV2EventMissingMethodBeforeNetwork(): void
    {
        $service = new StrictIngestService();
        $client = $this->client($service);
        try {
            $client->ingest([
                'event' => ['type' => 'http_request', 'path' => '/x'],
                'actor' => ['ip' => '203.0.113.5'],
            ]);
            $this->fail('expected ArgosValidationError');
        } catch (ArgosValidationError $e) {
            $this->assertStringContainsString('event.method', $e->getMessage());
        }
        $this->assertCount(0, $service->requests);
    }

    public function testBlockVerdictIsSurfacedAsBlock(): void
    {
        $service = new StrictIngestService();
        $client = $this->client($service);
        $event = $client->ingest(
            ['event_type' => 'search', 'query' => '<script>alert(1)</script>'],
            ['client_ip' => '203.0.113.66']
        );
        $this->assertTrue($event->isBlocked());
        $this->assertSame(0.99, $event->anomalyScore);
    }

    public function testAutoBlockWritesCacheAndCallsApi(): void
    {
        $service = new StrictIngestService();
        $client = $this->client($service, true);
        $event = $client->ingest(
            ['event_type' => 'search', 'query' => '<script>alert(1)</script>'],
            ['client_ip' => '198.51.100.77']
        );

        $this->assertTrue($event->isBlocked());
        $this->assertSame(
            ['blocked' => true, 'reason' => 'Auto-blocked: BLOCK verdict'],
            $client->isBlocked('198.51.100.77')
        );
        $this->assertSame([['ip' => '198.51.100.77', 'reason' => 'Auto-blocked: BLOCK verdict']], $service->blocks);
    }

    public function testBatchSurfacesBlockPerEvent(): void
    {
        $service = new StrictIngestService();
        $client = $this->client($service);
        $events = $client->ingestBatch(
            [
                ['event_type' => 'login', 'user_id' => 'u1'],
                ['event_type' => 'search', 'user_id' => 'u2', 'query' => 'DROP TABLE users'],
            ],
            [['client_ip' => '203.0.113.11'], ['client_ip' => '203.0.113.12']]
        );
        $this->assertCount(2, $events);
        $this->assertFalse($events[0]->isBlocked());
        $this->assertTrue($events[1]->isBlocked());
        $this->assertCount(2, $service->parsed);
    }
}
