<?php

namespace Argos\Tests\Client;

use Argos\Client\ArgosClient;
use Argos\Client\ArgosConfig;
use Argos\Application\UseCases\BlockEntity;
use Argos\Domain\Caching\BlocklistCache;
use Argos\Domain\Resilience\CircuitBreaker;
use Argos\Ports\Outbound\TransportRequest;
use Argos\Ports\Outbound\TransportResponse;
use Argos\Tests\Support\FakeClock;
use Argos\Tests\Support\FakeSpecSource;
use Argos\Tests\Support\FakeTransport;
use Argos\Tests\Support\RecordingDiagnostics;
use PHPUnit\Framework\TestCase;

class ClientTest extends TestCase
{
    private const ENV = 'f5256970-7c07-78c5-3a85-203022e59a95';

    private function client(FakeTransport $transport, ?ArgosConfig $config = null, ?FakeClock $clock = null): ArgosClient
    {
        return new ArgosClient(
            $config ?? new ArgosConfig(apiKey: 'k', environmentId: self::ENV),
            $transport,
            new FakeSpecSource(null),
            $clock ?? new FakeClock(),
            new RecordingDiagnostics()
        );
    }

    public function testConfigurationIsMergedAndExposed(): void
    {
        $client = $this->client(new FakeTransport());
        $this->assertSame('k', $client->getConfig()->apiKey);
        $this->assertSame(30, $client->getConfig()->timeout);
        $this->assertSame(3600, $client->getConfig()->specCacheTTL);
    }

    public function testIngestNormalisesFlatEvent(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{"event_id":"e1","verdict":"ALLOW"}'));
        $client = $this->client($transport);
        $event = $client->ingest(['event_type' => 'login', 'user_id' => 'u1'], ['client_ip' => '203.0.113.5']);
        $this->assertSame('e1', $event->id);

        $payload = (array) $transport->lastRequest()->body['payload'];
        $this->assertSame('login', $payload['event']['type']);
        $this->assertSame('203.0.113.5', $payload['actor']['ip']);
    }

    public function testQueueAndFlush(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{"events":[{"event_id":"e1"}]}'));
        $client = $this->client($transport);
        $client->queueEvent(['event_type' => 'login'], ['client_ip' => '203.0.113.5']);
        $this->assertCount(1, $client->flushQueue());
        $this->assertSame('/api/v1/ingest/batch', $transport->lastRequest()->endpoint);
        $this->assertCount(0, $client->flushQueue());
    }

    public function testBlocklistOperations(): void
    {
        $transport = new FakeTransport(function (TransportRequest $request) {
            if ($request->method === 'GET' && str_contains($request->endpoint, '/check')) {
                return new TransportResponse(200, '{"blocked":true,"reason":"ip-rule"}');
            }
            if ($request->method === 'GET') return new TransportResponse(200, '[{"id":"a"}]');
            return new TransportResponse(200, '{"id":"new"}');
        });
        $client = $this->client($transport);

        $this->assertTrue($client->isBlocked('203.0.113.1')['blocked']);
        $this->assertSame('new', $client->blockIP('203.0.113.1', self::ENV)['id']);
        $this->assertSame('new', $client->blockUser('u1', self::ENV, 'abuse')['id']);
        $this->assertSame([['id' => 'a']], $client->getBlocklist());
        $client->unblock('a');
        $this->assertSame('DELETE', $transport->lastRequest()->method);
    }

    public function testInitializeDetectsEnvironment(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{"environment_id":"detected"}'));
        $config = new ArgosConfig(apiKey: 'k');
        $client = $this->client($transport, $config);
        $this->assertTrue($client->initialize());
        $this->assertSame('detected', $client->getConfig()->environmentId);
    }

    public function testHealthAndDecision(): void
    {
        $transport = new FakeTransport(function (TransportRequest $request) {
            return $request->endpoint === '/health'
                ? new TransportResponse(200, '{}')
                : new TransportResponse(200, '{"verdict":"BLOCK","reason":"ml"}');
        });
        $client = $this->client($transport);
        $this->assertTrue($client->healthCheck());
        $this->assertTrue($client->getDecision('e1')->isBlocked());
    }

    public function testCloseFlushesQueue(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{"events":[]}'));
        $client = $this->client($transport);
        $client->queueEvent(['event_type' => 'x'], ['client_ip' => '203.0.113.5']);
        $client->close();
        $this->assertCount(1, $transport->requests);
    }
}
