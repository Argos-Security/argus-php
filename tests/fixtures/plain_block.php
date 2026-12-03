<?php
/**
 * Subprocess fixture: a blocklisted IP must produce a 403 JSON body and exit
 * before the application callback runs.
 */

require __DIR__ . '/../../vendor/autoload.php';

use Argos\Client\ArgosClient;
use Argos\Client\ArgosConfig;
use Argos\Middleware\PlainPHP\ArgosMiddleware;
use Argos\Ports\Outbound\TransportRequest;
use Argos\Ports\Outbound\TransportResponse;
use Argos\Tests\Support\FakeClock;
use Argos\Tests\Support\FakeSpecSource;
use Argos\Tests\Support\FakeTransport;
use Argos\Tests\Support\RecordingDiagnostics;

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/';
$_SERVER['REMOTE_ADDR'] = '203.0.113.10';
$_SERVER['HTTP_USER_AGENT'] = 'fixture';
$_SERVER['HTTP_HOST'] = 'localhost';

$transport = new FakeTransport(function (TransportRequest $request) {
    if (str_contains($request->endpoint, '/check')) {
        return new TransportResponse(200, '{"blocked":true,"reason":"ip_blocked"}');
    }
    return new TransportResponse(500, '{"error":"should not ingest"}');
});

$client = new ArgosClient(
    new ArgosConfig(apiKey: 'k', environmentId: 'f5256970-7c07-78c5-3a85-203022e59a95'),
    $transport,
    new FakeSpecSource(null),
    new FakeClock(),
    new RecordingDiagnostics()
);

$middleware = new ArgosMiddleware($client, ['blocklist_check' => true, 'mode' => 'sync']);
$middleware->run(function () {
    echo 'DOWNSTREAM_RAN';
});
