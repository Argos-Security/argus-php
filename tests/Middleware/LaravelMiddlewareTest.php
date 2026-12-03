<?php

namespace Argos\Tests\Middleware;

use Argos\Client\ArgosClient;
use Argos\Client\ArgosConfig;
use Argos\Middleware\Laravel\ArgosMiddleware;
use Argos\Ports\Outbound\TransportRequest;
use Argos\Ports\Outbound\TransportResponse;
use Argos\Tests\Support\FakeClock;
use Argos\Tests\Support\FakeSpecSource;
use Argos\Tests\Support\FakeTransport;
use Argos\Tests\Support\RecordingDiagnostics;
use Illuminate\Http\Request;
use Illuminate\Http\Response;
use PHPUnit\Framework\TestCase;

class LaravelMiddlewareTest extends TestCase
{
    private const ENV = 'f5256970-7c07-78c5-3a85-203022e59a95';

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

    public function testAllowsRequestAndSetsVerdictHeaders(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{"event_id":"e1","verdict":"ALLOW"}'));
        $mw = new ArgosMiddleware(['blocklist_check' => false], $this->client($transport));
        $request = Request::create('/api/todos', 'GET');

        $response = $mw->handle($request, fn () => new Response('ok', 200));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('allow', $response->headers->get('X-Argos-Verdict'));
        $this->assertSame('ok', $response->getContent());
        $this->assertSame('/api/v1/ingest', $transport->lastRequest()->endpoint);
        $payload = (array) $transport->lastRequest()->body['payload'];
        $this->assertSame('/api/todos', $payload['event']['path']);
        $this->assertSame('127.0.0.1', $payload['actor']['ip']);
    }

    public function testBlocksWith403(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(403, '{"event_id":"e1","verdict":"BLOCK","anomaly_score":0.91}'));
        $mw = new ArgosMiddleware(['blocklist_check' => false], $this->client($transport));
        $request = Request::create('/api/todos', 'POST');

        $response = $mw->handle($request, fn () => new Response('should not be returned', 200));

        $this->assertSame(403, $response->getStatusCode());
        $body = json_decode($response->getContent(), true);
        $this->assertSame('Access denied', $body['error']);
    }

    public function testSkipsExcludedPath(): void
    {
        $transport = new FakeTransport();
        $mw = new ArgosMiddleware(['blocklist_check' => false], $this->client($transport));
        $request = Request::create('/health', 'GET');

        $response = $mw->handle($request, fn () => new Response('healthy', 200));

        $this->assertSame(200, $response->getStatusCode());
        $this->assertCount(0, $transport->requests, 'excluded path must not ingest');
    }

    public function testBlockedIpShortCircuits(): void
    {
        $transport = new FakeTransport(fn () => new TransportResponse(200, '{"blocked":true,"reason":"abuse"}'));
        $mw = new ArgosMiddleware(['blocklist_check' => true], $this->client($transport));
        $request = Request::create('/api/todos', 'GET');

        $response = $mw->handle($request, fn () => new Response('ok', 200));

        $this->assertSame(403, $response->getStatusCode());
        foreach ($transport->requests as $sent) {
            $this->assertStringNotContainsString('/api/v1/ingest', $sent->endpoint);
        }
    }

    public function testAsyncModeQueues(): void
    {
        $transport = new FakeTransport(fn (TransportRequest $r) => new TransportResponse(200, '{"events":[]}'));
        $mw = new ArgosMiddleware(['blocklist_check' => false, 'mode' => 'async'], $this->client($transport));
        $request = Request::create('/api/todos', 'GET');

        $response = $mw->handle($request, fn () => new Response('ok', 200));
        $this->assertSame(200, $response->getStatusCode());
        $this->assertSame('async_pending', $response->headers->get('X-Argos-Reason'));
        $this->assertCount(0, $transport->requests, 'async mode must not block on ingest');
    }
}
