<?php
/**
 * Micro-benchmarks for the documented PHP performance claims.
 *
 *   composer install
 *   php bench/run.php
 *
 * In-memory ports only: no network, no sleeps. Machine-dependent; the numbers
 * committed to docs/benchmarks.md were produced by this script.
 */

require __DIR__ . '/../vendor/autoload.php';

use Argos\Application\Services\SpecValidationService;
use Argos\Application\UseCases\BlockEntity;
use Argos\Application\UseCases\CheckAccess;
use Argos\Application\UseCases\IngestEvent;
use Argos\Client\IpUtils;
use Argos\Domain\Caching\BlocklistCache;
use Argos\Domain\Configuration\ArgosConfig;
use Argos\Domain\Events\EventNormalizer;
use Argos\Domain\Resilience\CircuitBreaker;
use Argos\Domain\Validation\MetadataValidator;
use Argos\Middleware\PlainPHP\ArgosMiddleware;
use Argos\Ports\Outbound\TransportRequest;
use Argos\Ports\Outbound\TransportResponse;
use Argos\Tests\Support\FakeClock;
use Argos\Tests\Support\FakeSpecSource;
use Argos\Tests\Support\FakeTransport;
use Argos\Tests\Support\RecordingDiagnostics;

const ENV = 'f5256970-7c07-78c5-3a85-203022e59a95';

/** @return array{us: float, ops: int} */
function bench(string $name, int $iterations, callable $fn): array
{
    for ($i = 0; $i < min($iterations, 2000); $i++) $fn($i);

    $samples = [];
    for ($s = 0; $s < 5; $s++) {
        $start = hrtime(true);
        for ($i = 0; $i < $iterations; $i++) $fn($i);
        $samples[] = (hrtime(true) - $start) / 1e6;
    }
    sort($samples);
    $median = $samples[intdiv(count($samples), 2)];
    $usPerOp = ($median * 1000) / $iterations;

    printf("| %s | %s | %.4f | %s |\n", $name, number_format($iterations), $usPerOp, number_format(1_000_000 / $usPerOp));
    return ['us' => $usPerOp, 'ops' => (int) (1_000_000 / $usPerOp)];
}

$clock = new FakeClock();
$config = new ArgosConfig(apiKey: 'bench', environmentId: ENV);
$diag = new RecordingDiagnostics();

$cache = new BlocklistCache(60, $clock);
$cache->set('ip:203.0.113.9', ['blocked' => false, 'reason' => '']);

$accessTransport = new FakeTransport(fn () => new TransportResponse(200, '{"blocked":false,"reason":""}'));
$accessCache = new BlocklistCache(60, $clock);
$accessCache->set('ip:203.0.113.9', ['blocked' => false, 'reason' => '']);
$access = new CheckAccess($accessTransport, $accessCache, new CircuitBreaker(5, 60, $clock));

$transport = new FakeTransport(fn () => new TransportResponse(200, '{"event_id":"e","verdict":"ALLOW","anomaly_score":0.01}'));
$breaker = new CircuitBreaker(5, 60, $clock);
$block = new BlockEntity($transport, $breaker);
$spec = new SpecValidationService(new FakeSpecSource(null), 3600, $clock, $diag);
$ingest = new IngestEvent($config, $transport, $spec, new BlocklistCache(60, $clock), $breaker, $block, $diag);

$_SERVER['REQUEST_METHOD'] = 'GET';
$_SERVER['REQUEST_URI'] = '/api/todos';
$_SERVER['REMOTE_ADDR'] = '203.0.113.9';
$_SERVER['HTTP_USER_AGENT'] = 'bench';
$_SERVER['HTTP_HOST'] = 'localhost';
$middleware = new ArgosMiddleware(
    new Argos\Client\ArgosClient(
        new Argos\Client\ArgosConfig(apiKey: 'bench', environmentId: ENV),
        $transport,
        new FakeSpecSource(null),
        $clock,
        $diag
    ),
    ['blocklist_check' => true, 'mode' => 'sync']
);

echo "Argos PHP SDK benchmarks — PHP " . PHP_VERSION . "\n\n";
echo "| Benchmark | Iterations | µs/op | ops/sec |\n";
echo "| --- | ---: | ---: | ---: |\n";

bench('BlocklistCache::get() cache hit', 1_000_000, fn () => $cache->get('ip:203.0.113.9'));
bench('CheckAccess::isIpBlocked() cached decision', 200_000, fn () => $access->isIpBlocked('203.0.113.9'));
bench('IngestEvent::execute() end-to-end (in-memory transport)', 10_000, function () use ($ingest, $transport) {
    $ingest->execute(['event_type' => 'login', 'user_id' => 'u1'], ['client_ip' => '203.0.113.9']);
    if (count($transport->requests) > 1000) $transport->requests = [];
});
bench('EventNormalizer + MetadataValidator', 300_000, function () {
    $meta = EventNormalizer::normalize(['actor' => ['ip' => '203.0.113.9', 'user_id' => 'u1']], null, ENV);
    MetadataValidator::validate($meta);
});
bench('IpUtils::extractClientIp()', 500_000, fn () => IpUtils::extractClientIp('10.0.0.5', '198.51.100.7', null, ['10.0.0.0/8']));
bench('PlainPHP middleware allow path', 5_000, function () use ($middleware, $transport) {
    $middleware->run(function () {});
    if (count($transport->requests) > 1000) $transport->requests = [];
});
