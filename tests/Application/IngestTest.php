<?php

namespace Argos\Tests\Application;

use Argos\Application\Services\SpecValidationService;
use Argos\Application\UseCases\BlockEntity;
use Argos\Application\UseCases\IngestBatch;
use Argos\Application\UseCases\IngestEvent;
use Argos\Domain\Caching\BlocklistCache;
use Argos\Domain\Configuration\ArgosConfig;
use Argos\Domain\Errors\ArgosAuthenticationError;
use Argos\Domain\Errors\ArgosCircuitOpenError;
use Argos\Domain\Errors\ArgosValidationError;
use Argos\Domain\Resilience\CircuitBreaker;
use Argos\Ports\Outbound\TransportRequest;
use Argos\Ports\Outbound\TransportResponse;
use Argos\Tests\Support\FakeClock;
use Argos\Tests\Support\FakeSpecSource;
use Argos\Tests\Support\FakeTransport;
use Argos\Tests\Support\RecordingDiagnostics;
use Argos\Tests\Support\StrictIngestService;
use PHPUnit\Framework\TestCase;

class IngestTest extends TestCase
{
    private const ENV = 'f5256970-7c07-78c5-3a85-203022e59a95';

    private function config(array $overrides = []): ArgosConfig
    {
        return new ArgosConfig(
            apiKey: 'k',
            environmentId: self::ENV,
            autoBlockOnBlock: $overrides['autoBlockOnBlock'] ?? false,
            maxRetries: 0,
            retryJitter: false,
        );
    }

    private function makeIngest(FakeTransport $transport, ?ArgosConfig $config = null, ?BlocklistCache $cache = null, ?CircuitBreaker $breaker = null, array &$refs = []): IngestEvent
    {
        $clock = new FakeClock();
        $config ??= $this->config();
        $cache ??= new BlocklistCache(60, $clock);
        $breaker ??= new CircuitBreaker(5, 60, $clock);
        $diag = new RecordingDiagnostics();
        $block = new BlockEntity($transport, $breaker);
        $spec = new SpecValidationService(new FakeSpecSource(null), 3600, $clock, $diag);
        $refs = ['cache' => $cache, 'breaker' => $breaker, 'clock' => $clock, 'diag' => $diag, 'block' => $block];
        return new IngestEvent($config, $transport, $spec, $cache, $breaker, $block, $diag);
    }

    public function testFlatEventIsNormalisedAndSentAsV2(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{"event_id":"e1","verdict":"ALLOW","anomaly_score":0.1}'));
        $ingest = $this->makeIngest($transport);

        $event = $ingest->execute(
            ['event_type' => 'login', 'user_id' => 'u1', 'status' => 'success'],
            ['client_ip' => '203.0.113.5']
        );

        $this->assertSame('e1', $event->id);
        $this->assertSame('ALLOW', $event->signal);

        $request = $transport->lastRequest();
        $this->assertSame('POST', $request->method);
        $this->assertSame('/api/v1/ingest', $request->endpoint);
        $payload = (array) $request->body['payload'];
        $this->assertSame(2, $payload['schema_version']);
        $this->assertSame('login', $payload['event']['type']);
        $this->assertSame('POST', $payload['event']['method']);
        $this->assertSame('/', $payload['event']['path']);
        $this->assertSame('203.0.113.5', $payload['actor']['ip']);
        $this->assertSame('u1', $payload['actor']['user_id']);
    }

    public function testRejectsInvalidMetadataBeforeNetwork(): void
    {
        $transport = new FakeTransport();
        $ingest = $this->makeIngest($transport);
        try {
            $ingest->execute(['event_type' => 'login'], ['client_ip' => 'not-an-ip']);
            $this->fail('expected validation error');
        } catch (ArgosValidationError $e) {
            $this->assertStringContainsString('client_ip', $e->getMessage());
        }
        $this->assertCount(0, $transport->requests);
    }

    public function testSurfaces401(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(401, '{"error":"bad key"}'));
        $ingest = $this->makeIngest($transport);
        $this->expectException(ArgosAuthenticationError::class);
        $ingest->execute(['event_type' => 'login'], ['client_ip' => '203.0.113.5']);
    }

    public function testThrowsWhenCircuitOpen(): void
    {
        $transport = new FakeTransport();
        $breaker = new CircuitBreaker(1, 60, new FakeClock());
        $breaker->recordFailure();
        $ingest = $this->makeIngest($transport, null, null, $breaker);
        $this->expectException(ArgosCircuitOpenError::class);
        $ingest->execute(['event_type' => 'login'], ['client_ip' => '203.0.113.5']);
    }

    public function testRecordsBreakerFailureOn5xx(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(500, '{"error":"down"}'));
        $refs = [];
        $ingest = $this->makeIngest($transport, null, null, null, $refs);
        try { $ingest->execute(['event_type' => 'login'], ['client_ip' => '203.0.113.5']); } catch (\Throwable $e) {}
        $this->assertSame(1, $refs['breaker']->getFailureCount());
    }

    public function testAttachesSpecValidationMetadata(): void
    {
        $spec = new SpecValidationService(
            new FakeSpecSource('{"paths":{"/api/todos":{"post":{}}}}'),
            3600, new FakeClock(), new RecordingDiagnostics()
        );
        $spec->initialize();
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{"event_id":"e"}'));
        $clock = new FakeClock();
        $breaker = new CircuitBreaker(5, 60, $clock);
        $block = new BlockEntity($transport, $breaker);
        $ingest = new IngestEvent($this->config(), $transport, $spec, new BlocklistCache(60, $clock), $breaker, $block, new RecordingDiagnostics());

        $ingest->execute([
            'event' => ['type' => 'http_request', 'method' => 'POST', 'path' => '/api/todos'],
            'actor' => ['ip' => '203.0.113.5'],
            'data' => ['headers' => [], 'query' => [], 'body' => '{"a":1}'],
        ]);

        $meta = (array) $transport->lastRequest()->body['metadata'];
        $this->assertArrayHasKey('sdk_validation', $meta);
        $this->assertTrue(json_decode($meta['sdk_validation'], true)['valid']);
    }

    public function testBatchSendsNormalisedPackets(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{"events":[{"event_id":"e1"},{"event_id":"e2"}]}'));
        $clock = new FakeClock();
        $breaker = new CircuitBreaker(5, 60, $clock);
        $cache = new BlocklistCache(60, $clock);
        $block = new BlockEntity($transport, $breaker);
        $batch = new IngestBatch($this->config(), $transport, $breaker, $block, $cache, new RecordingDiagnostics());

        $events = $batch->execute(
            [['user_id' => 'a'], ['user_id' => 'b']],
            [['client_ip' => '203.0.113.5'], ['client_ip' => '203.0.113.6']]
        );

        $this->assertSame(['e1', 'e2'], array_map(fn ($e) => $e->id, $events));
        $packets = $transport->lastRequest()->body['events'];
        $this->assertSame('203.0.113.5', ((array) $packets[0]['payload'])['actor']['ip']);
        $this->assertSame(2, ((array) $packets[0]['payload'])['schema_version']);
    }

    public function testBatchAutoBlocksBlockVerdict(): void
    {
        $transport = new FakeTransport(function (TransportRequest $request) {
            if ($request->endpoint === '/api/v1/ingest/batch') {
                return new TransportResponse(200, '{"events":[{"event_id":"e1","verdict":"BLOCK"}]}');
            }
            return new TransportResponse(200, '{"id":"entry-1"}');
        });
        $clock = new FakeClock();
        $breaker = new CircuitBreaker(5, 60, $clock);
        $cache = new BlocklistCache(60, $clock);
        $block = new BlockEntity($transport, $breaker);
        $batch = new IngestBatch(
            $this->config(['autoBlockOnBlock' => true]),
            $transport, $breaker, $block, $cache, new RecordingDiagnostics()
        );

        $batch->execute([['user_id' => 'a']], [['client_ip' => '198.51.100.9']]);
        $this->assertSame(['blocked' => true, 'reason' => 'Auto-blocked: BLOCK batch verdict'], $cache->get('ip:198.51.100.9'));
        $blockRequest = $transport->lastRequest();
        $this->assertSame('/api/v1/admin/blocklist', $blockRequest->endpoint);
        $this->assertSame('198.51.100.9', $blockRequest->body['value']);
    }
}
