<?php

namespace Argos\Tests\Application;

use Argos\Application\Services\SpecValidationService;
use Argos\Application\UseCases\BlockEntity;
use Argos\Application\UseCases\CheckAccess;
use Argos\Application\UseCases\EventQueue;
use Argos\Application\UseCases\GetDecision;
use Argos\Application\UseCases\HealthCheck;
use Argos\Application\UseCases\IngestBatch;
use Argos\Domain\Caching\BlocklistCache;
use Argos\Domain\Configuration\ArgosConfig;
use Argos\Domain\Resilience\CircuitBreaker;
use Argos\Ports\Outbound\TransportRequest;
use Argos\Ports\Outbound\TransportResponse;
use Argos\Tests\Support\FakeClock;
use Argos\Tests\Support\FakeSpecSource;
use Argos\Tests\Support\FakeTransport;
use Argos\Tests\Support\RecordingDiagnostics;
use PHPUnit\Framework\TestCase;

class UseCasesTest extends TestCase
{
    private const ENV = 'f5256970-7c07-78c5-3a85-203022e59a95';

    public function testCheckAccessUsesIpAndUserEndpointsAndCaches(): void
    {
        $transport = new FakeTransport(function (TransportRequest $request) {
            return $request->endpoint === '/api/v1/admin/blocklist/ip/check'
                ? new TransportResponse(200, '{"blocked":true,"reason":"abuse"}')
                : new TransportResponse(200, '{"blocked":false,"reason":""}');
        });
        $clock = new FakeClock();
        $cache = new BlocklistCache(60, $clock);
        $access = new CheckAccess($transport, $cache, new CircuitBreaker(2, 60, $clock));

        $this->assertSame(['blocked' => true, 'reason' => 'abuse'], $access->isIpBlocked('203.0.113.1'));
        $this->assertSame(['blocked' => true, 'reason' => 'abuse'], $access->isIpBlocked('203.0.113.1'));
        $this->assertCount(1, $transport->requests, 'second call must hit the cache');
        $this->assertSame('/api/v1/admin/blocklist/ip/check', $transport->requests[0]->endpoint);
        $this->assertSame(['ip' => '203.0.113.1'], $transport->requests[0]->query);

        $access->isUserBlocked('u1');
        $this->assertSame('/api/v1/admin/blocklist/user/check', $transport->lastRequest()->endpoint);
    }

    public function testCheckAccessCombinesReasons(): void
    {
        $transport = new FakeTransport(function (TransportRequest $request) {
            return str_ends_with($request->endpoint, '/ip/check')
                ? new TransportResponse(200, '{"blocked":true,"reason":"ip-rule"}')
                : new TransportResponse(200, '{"blocked":true,"reason":"user-rule"}');
        });
        $clock = new FakeClock();
        $access = new CheckAccess($transport, new BlocklistCache(60, $clock), new CircuitBreaker(2, 60, $clock));
        $status = $access->checkAccess('203.0.113.1', 'u1');
        $this->assertTrue($status->blocked);
        $this->assertTrue($status->ipBlocked);
        $this->assertTrue($status->userBlocked);
        $this->assertSame('ip-rule', $status->blockReason);
    }

    public function testCheckAccessFailsOpenAndFeedsBreaker(): void
    {
        $transport = new FakeTransport(fn () => throw new \RuntimeException('offline'));
        $clock = new FakeClock();
        $breaker = new CircuitBreaker(1, 60, $clock);
        $access = new CheckAccess($transport, new BlocklistCache(60, $clock), $breaker);
        $result = $access->isIpBlocked('203.0.113.2');
        $this->assertFalse($result['blocked']);
        $this->assertTrue($breaker->isOpen());
    }

    public function testCheckAccessSkipsNetworkWhenCircuitOpen(): void
    {
        $transport = new FakeTransport();
        $clock = new FakeClock();
        $breaker = new CircuitBreaker(1, 60, $clock);
        $breaker->recordFailure();
        $access = new CheckAccess($transport, new BlocklistCache(60, $clock), $breaker);
        $this->assertFalse($access->isIpBlocked('203.0.113.3')['blocked']);
        $this->assertCount(0, $transport->requests);
    }

    public function testCacheExpires(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{"blocked":true,"reason":"r"}'));
        $clock = new FakeClock();
        $access = new CheckAccess($transport, new BlocklistCache(60, $clock), new CircuitBreaker(5, 60, $clock));
        $access->isIpBlocked('203.0.113.4');
        $clock->advance(61);
        $access->isIpBlocked('203.0.113.4');
        $this->assertCount(2, $transport->requests);
    }

    public function testBlockEntityPayloadsAndList(): void
    {
        $transport = new FakeTransport(function (TransportRequest $request) {
            if ($request->method === 'GET') return new TransportResponse(200, '[{"id":"a"}]');
            if ($request->method === 'DELETE') return new TransportResponse(200, '{}');
            return new TransportResponse(200, '{"id":"new"}');
        });
        $clock = new FakeClock();
        $block = new BlockEntity($transport, new CircuitBreaker(5, 60, $clock));

        $this->assertSame(['id' => 'new'], $block->blockIp('203.0.113.1', self::ENV, 'scanner'));
        $this->assertSame('POST', $transport->lastRequest()->method);
        $this->assertSame('/api/v1/admin/blocklist', $transport->lastRequest()->endpoint);
        $this->assertSame([
            'type' => 'ip', 'value' => '203.0.113.1',
            'environment_id' => self::ENV, 'reason' => 'scanner',
        ], $transport->lastRequest()->body);

        $block->blockUser('u1', self::ENV);
        $this->assertSame('user', $transport->lastRequest()->body['type']);
        $this->assertArrayNotHasKey('reason', $transport->lastRequest()->body);

        $block->unblock('id/with space');
        $this->assertSame('/api/v1/admin/blocklist/id%2Fwith%20space', $transport->lastRequest()->endpoint);

        $this->assertSame([['id' => 'a']], $block->list());
    }

    public function testGetDecisionDefaultsToAllow(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{"verdict":"BLOCK","reason":"ml","event_id":"e1"}'));
        $clock = new FakeClock();
        $decision = (new GetDecision($transport, new CircuitBreaker(5, 60, $clock)))->execute('e/1');
        $this->assertSame('block', $decision->verdict);
        $this->assertSame('ml', $decision->reason);
        $this->assertSame('/api/v1/events/e%2F1/decision', $transport->lastRequest()->endpoint);

        $transport->setHandler(fn () => new TransportResponse(200, '{}'));
        $this->assertTrue((new GetDecision($transport, new CircuitBreaker(5, 60, $clock)))->execute('e2')->isAllowed());
    }

    public function testHealthCheckReturnsBoolAndNeverThrows(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{}'));
        $this->assertTrue((new HealthCheck($transport))->execute());

        $transport->setHandler(fn () => new TransportResponse(503, ''));
        $this->assertFalse((new HealthCheck($transport))->execute());

        $transport->setHandler(fn () => throw new \RuntimeException('offline'));
        $this->assertFalse((new HealthCheck($transport))->execute());
    }

    public function testEventQueueFlushesInBatchesAndDropsOldest(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{"events":[{"event_id":"e1"},{"event_id":"e2"}]}'));
        $clock = new FakeClock();
        $breaker = new CircuitBreaker(5, 60, $clock);
        $config = new ArgosConfig(
            apiKey: 'k', environmentId: self::ENV, batchSize: 2, maxQueueSize: 2,
            autoBlockOnBlock: false
        );
        $batch = new IngestBatch($config, $transport, $breaker, new BlockEntity($transport, $breaker), new BlocklistCache(60, $clock), new RecordingDiagnostics());
        $queue = new EventQueue($config, $batch, new RecordingDiagnostics());

        $queue->enqueue(['user_id' => 'first'], ['client_ip' => '203.0.113.1']);
        $queue->enqueue(['user_id' => 'second'], ['client_ip' => '203.0.113.2']);
        // batchSize reached -> auto-flushed
        $this->assertSame('POST', $transport->lastRequest()->method);
        $this->assertSame('/api/v1/ingest/batch', $transport->lastRequest()->endpoint);

        $transport->requests = [];
        $queue->enqueue(['user_id' => 'a'], ['client_ip' => '203.0.113.3']);
        $queue->enqueue(['user_id' => 'b'], ['client_ip' => '203.0.113.4']);
        $queue->enqueue(['user_id' => 'c'], ['client_ip' => '203.0.113.5']);
        $events = $queue->flush();
        $this->assertNotEmpty($events);
        $this->assertSame([], $queue->flush());
    }
}
