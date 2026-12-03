<?php

namespace Argos\Tests\Middleware;

use Argos\Client\ArgosClient;
use Argos\Client\ArgosConfig;
use Argos\Middleware\WordPress\ArgosMiddleware;
use Argos\Ports\Outbound\TransportRequest;
use Argos\Ports\Outbound\TransportResponse;
use Argos\Tests\Support\FakeClock;
use Argos\Tests\Support\FakeSpecSource;
use Argos\Tests\Support\FakeTransport;
use Argos\Tests\Support\RecordingDiagnostics;
use PHPUnit\Framework\TestCase;

class WordPressMiddlewareTest extends TestCase
{
    private const ENV = 'f5256970-7c07-78c5-3a85-203022e59a95';

    protected function setUp(): void
    {
        $GLOBALS['wp_transients'] = [];
        $GLOBALS['wp_actions'] = [];
        $GLOBALS['wp_options'] = [];
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
        $_SERVER['HTTP_USER_AGENT'] = 'wp-test';
    }

    private function client(FakeTransport $transport): ArgosClient
    {
        return new ArgosClient(
            new ArgosConfig(apiKey: 'k', environmentId: self::ENV),
            $transport,
            new FakeSpecSource(null),
            new FakeClock(),
            new RecordingDiagnostics()
        );
    }

    public function testSyncModeIngestsAndStoresVerdict(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{"event_id":"e1","verdict":"ALLOW"}'));
        $mw = new ArgosMiddleware(['blocklist_check' => false, 'mode' => 'sync'], $this->client($transport));

        $mw->run();

        $this->assertSame('/api/v1/ingest', $transport->lastRequest()->endpoint);
        $payload = (array) $transport->lastRequest()->body['payload'];
        $this->assertSame('/', $payload['event']['path']);
        $this->assertSame('203.0.113.10', $payload['actor']['ip']);
        $this->assertArrayHasKey('argos_last_verdict_' . md5('203.0.113.10'), $GLOBALS['wp_transients']);
    }

    public function testExcludedPathIsSkipped(): void
    {
        $_SERVER['REQUEST_URI'] = '/health';
        $transport = new FakeTransport();
        $mw = new ArgosMiddleware(['blocklist_check' => false], $this->client($transport));

        $mw->run();
        $this->assertCount(0, $transport->requests);
    }

    public function testAsyncModeQueuesOnShutdownHook(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{"events":[]}'));
        $mw = new ArgosMiddleware(['blocklist_check' => false, 'mode' => 'async'], $this->client($transport));

        $mw->run();
        $this->assertArrayHasKey('shutdown', $GLOBALS['wp_actions']);
        $this->assertCount(0, $transport->requests);
    }

    public function testLocalBlocklistManagement(): void
    {
        $transport = new FakeTransport();
        $mw = new ArgosMiddleware(['blocklist_check' => false], $this->client($transport));
        $this->assertSame([], $mw->getBlocklist());

        $GLOBALS['wp_transients']['argos_blocked_ips'] = ['203.0.113.50' => ['reason' => 'x', 'blocked_at' => 1]];
        $other = new ArgosMiddleware(['blocklist_check' => false], $this->client($transport));
        $this->assertArrayHasKey('203.0.113.50', $other->getBlocklist());
        $other->unblockIP('203.0.113.50');
        $this->assertArrayNotHasKey('203.0.113.50', $other->getBlocklist());
    }
}
