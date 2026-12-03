<?php

namespace Argos\Tests\Middleware;

use Argos\Client\ArgosClient;
use Argos\Client\ArgosConfig;
use Argos\Middleware\PlainPHP\ArgosMiddleware;
use Argos\Ports\Outbound\TransportRequest;
use Argos\Ports\Outbound\TransportResponse;
use Argos\Tests\Support\FakeClock;
use Argos\Tests\Support\FakeSpecSource;
use Argos\Tests\Support\FakeTransport;
use Argos\Tests\Support\RecordingDiagnostics;
use PHPUnit\Framework\TestCase;

class PlainPhpMiddlewareTest extends TestCase
{
    private const ENV = 'f5256970-7c07-78c5-3a85-203022e59a95';

    protected function setUp(): void
    {
        $_SERVER['REQUEST_METHOD'] = 'GET';
        $_SERVER['REQUEST_URI'] = '/';
        $_SERVER['REMOTE_ADDR'] = '203.0.113.10';
        $_SERVER['HTTP_USER_AGENT'] = 'plain-test';
        $_SERVER['HTTP_HOST'] = 'localhost';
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

    public function testAllowsRequestAndIngests(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{"event_id":"e1","verdict":"ALLOW"}'));
        $middleware = new ArgosMiddleware($this->client($transport), ['blocklist_check' => false, 'mode' => 'sync']);

        $called = false;
        $middleware->run(function () use (&$called) { $called = true; });

        $this->assertTrue($called);
        $this->assertSame('/api/v1/ingest', $transport->lastRequest()->endpoint);
        $payload = (array) $transport->lastRequest()->body['payload'];
        $this->assertSame('/', $payload['event']['path']);
        $this->assertSame('203.0.113.10', $payload['actor']['ip']);
    }

    public function testExcludedPathSkipsEverything(): void
    {
        $_SERVER['REQUEST_URI'] = '/health';
        $transport = new FakeTransport();
        $middleware = new ArgosMiddleware($this->client($transport));

        $called = false;
        $middleware->run(function () use (&$called) { $called = true; });

        $this->assertTrue($called);
        $this->assertCount(0, $transport->requests);
    }

    public function testAsyncModeQueuesWithoutNetwork(): void
    {
        $transport = new FakeTransport();
        $middleware = new ArgosMiddleware($this->client($transport), ['blocklist_check' => false, 'mode' => 'async']);

        $called = false;
        $middleware->run(function () use (&$called) { $called = true; });

        $this->assertTrue($called);
        $this->assertCount(0, $transport->requests);
    }

    public function testBlockedIpExitsWith403Json(): void
    {
        $script = __DIR__ . '/../fixtures/plain_block.php';
        $output = shell_exec(escapeshellarg(PHP_BINARY) . ' ' . escapeshellarg($script) . ' 2>&1');
        $this->assertIsString($output);
        $this->assertStringContainsString('"error":"Access denied"', $output);
        $this->assertStringContainsString('"reason":"ip_blocked"', $output);
    }
}
