# Argos Security SDK for PHP

Real-time threat detection and fraud prevention for PHP applications. The SDK
sends HTTP request events to the Argos gateway, returns the ML verdict, and can
block traffic from a TTL blocklist cache. First-class middleware is provided for
**Laravel**, **WordPress** and **plain PHP**.

> Published on Packagist as **`argossecops/argos-sdk`**.
> Documentation lives at [argossecops.com/docs](https://www.argossecops.com/docs).

[![CI](https://github.com/Argos-Security/argus-php/actions/workflows/ci.yml/badge.svg)](https://github.com/Argos-Security/argus-php/actions/workflows/ci.yml)
[![Packagist](https://img.shields.io/packagist/v/argossecops/argos-sdk.svg)](https://packagist.org/packages/argossecops/argos-sdk)
[![License: MIT](https://img.shields.io/badge/license-MIT-blue.svg)](LICENSE)

## Install

```bash
composer require argossecops/argos-sdk

# Work on the SDK itself
composer install          # installs dependencies (PHP >= 8.2 for dev, >= 8.0 runtime)
composer test             # PHPUnit suite
composer lint             # php -l over src/ and tests/
```

Dev dependencies are resolved against PHP **8.2** (`config.platform.php` in
`composer.json`), the lowest version in the CI matrix, so the committed
`composer.lock` is installable unchanged on PHP 8.2, 8.3 and 8.4. After editing
requirements, regenerate the lock with `composer update`; the platform pin keeps
the resolution at 8.2 even if you run a newer local PHP.

Or add a local checkout from a path repository:

```json
{
  "repositories": [{ "type": "path", "url": "../argus-php", "options": { "symlink": true } }],
  "require": { "argossecops/argos-sdk": "*" }
}
```

Runtime requirements: PHP **8.0+**, `ext-json`, `ext-curl`.

## Quick start

The bundled mock gateway implements the real contract, so this runs without
credentials:

```bash
php -S 127.0.0.1:19000 scripts/mock_gateway.php &
php examples/quickstart.php
```

```php
use Argos\Client\ArgosClient;
use Argos\Client\ArgosConfig;

$client = new ArgosClient(new ArgosConfig(
    apiKey: getenv('ARGOS_API_KEY') ?: 'your-api-key',
    autoBlockOnBlock: true,
));

$client->initialize(); // resolves environmentId via GET /api/v1/me

$event = $client->ingest(
    ['event_type' => 'login', 'user_id' => 'user_123', 'status' => 'success'],
    ['client_ip' => '203.0.113.10'], // required for flat events
);
echo $event->signal; // ALLOW | BLOCK | CHALLENGE
```

Real output of `php examples/quickstart.php` on this revision:

```text
[Argos-SDK] Auto-detected environment_id: f5256970-7c07-78c5-3a85-203022e59a95
environmentId: f5256970-7c07-78c5-3a85-203022e59a95
benign verdict: ALLOW anomaly: 0.01
malicious verdict: BLOCK anomaly: 0.99
isBlocked(198.51.100.77): true Auto-blocked: BLOCK verdict
health: ok
```

### Middleware

```php
// Laravel — register the class in a route group
Route::middleware([\Argos\Middleware\Laravel\ArgosMiddleware::class])
    ->group(fn () => Route::get('/secure-data', fn () => ['message' => 'Secure!']));

// Plain PHP
$middleware = new \Argos\Middleware\PlainPHP\ArgosMiddleware($client, ['mode' => 'sync']);
$middleware->run(function () {
    echo 'application body';
});
```

## Event contract

The gateway parses a strict v2 event:

```json
{
  "payload": {
    "schema_version": 2,
    "event": { "type": "http_request", "method": "GET", "path": "/api/todos", "timestamp": "2026-01-01T00:00:00Z" },
    "actor": { "ip": "203.0.113.10", "user_id": "user_123", "ua": "curl/8" },
    "data":  { "query": {}, "headers": {}, "body": "", "body_encoding": "json" }
  },
  "metadata": { "env_id": "<uuid>", "externalID": "user_123", "schema_version": "2" }
}
```

`POST /api/v1/ingest` with `X-API-Key` and `X-Environment-ID` (never
`Authorization`). `403` + `verdict: "BLOCK"` is a normal block, not an error.

**Flat events are normalised in-process** with the same rules as the other
Argos SDKs:

| Field | Source / default |
| --- | --- |
| `event.type` | `event_type` / `type` / `name` → `custom` |
| `event.method` | `method` → `POST` |
| `event.path` | `path` → `/` |
| `event.timestamp` | `timestamp` → now |
| `actor.ip` | `actor.ip` / `ip_address` / `ip` / `metadata.client_ip` — **required** |
| `actor.user_id` | `user_id` / `actor.user_id` / `metadata.externalID` → `anonymous` |
| `actor.ua` | `user_agent` / `ua` / `actor.ua` → `""` |
| `data.body` | `data.body` / `body`, otherwise JSON of unmapped flat fields |
| `data.query` / `data.headers` | when arrays, encoded as JSON objects |

A payload that cannot satisfy the parser is rejected **before** the request with
`ArgosValidationError` naming the missing field (`actor.ip`, `event.method`, …).

## Capability table

| Capability | Implementation | Proof |
| --- | --- | --- |
| Zero-config env detection (`GET /api/v1/me`) | `src/Application/UseCases/DetectEnvironment.php` | `tests/Client/ClientTest.php` |
| `POST /api/v1/ingest` envelope + headers, no `Authorization` | `src/Adapters/Http/CurlTransport.php`, `IngestEvent.php` | `tests/Contract/IngestContractTest.php` |
| Flat event → v2 normalisation / client-side rejection | `src/Domain/Events/EventNormalizer.php` | `tests/Domain/EventNormalizerTest.php`, `tests/Contract/IngestContractTest.php` |
| `403 BLOCK` surfaced as a block | `src/Application/Services/ResponseInterpreter.php` | `tests/Application/ResponseInterpreterTest.php`, `tests/Contract/IngestContractTest.php` |
| Auto-block on BLOCK (single + batch) | `IngestEvent.php`, `IngestBatch.php` | `tests/Contract/IngestContractTest.php`, `tests/Application/IngestTest.php` |
| Event batching + shutdown flush | `EventQueue.php`, `Composition/ArgosClient.php` | `tests/Application/UseCasesTest.php`, `tests/Client/ClientTest.php` |
| Laravel middleware (block, headers, excludes, async) | `src/Middleware/Laravel/ArgosMiddleware.php` | `tests/Middleware/LaravelMiddlewareTest.php` |
| WordPress middleware (local blocklist, async, skip) | `src/Middleware/WordPress/ArgosMiddleware.php` | `tests/Middleware/WordPressMiddlewareTest.php` |
| Plain-PHP middleware (allow/block/async/excludes) | `src/Middleware/PlainPHP/ArgosMiddleware.php` | `tests/Middleware/PlainPhpMiddlewareTest.php` + fixture |
| Circuit breaker (open/reset/fail-open) | `src/Domain/Resilience/CircuitBreaker.php` | `tests/Domain/ResilienceTest.php`, `tests/Application/UseCasesTest.php` |
| Exponential/linear/none retry + jitter + cap | `src/Domain/Resilience/RetryCalculator.php` | `tests/Domain/ResilienceTest.php` |
| TTL blocklist cache | `src/Domain/Caching/BlocklistCache.php` | `tests/Domain/ResilienceTest.php` |
| Blocklist check / block / unblock / list | `UseCases/CheckAccess.php`, `BlockEntity.php` | `tests/Application/UseCasesTest.php` |
| Decision + health | `GetDecision.php`, `HealthCheck.php` | `tests/Application/UseCasesTest.php` |
| OpenAPI cache, fail-open, 4 violation types | `SpecValidationService.php`, `OpenApiValidator.php` | `tests/Application/SpecValidationServiceTest.php`, `tests/Domain/OpenApiTest.php` |
| Metadata validation (UUID/IP/RFC3339/length) | `src/Domain/Validation/MetadataValidator.php` | `tests/Domain/MetadataValidatorTest.php` |
| Trusted-proxy IP extraction | `src/Client/IpUtils.php` | `tests/Client/IpUtilsTest.php` |
| Error taxonomy (401/403/429/5xx) | `src/Domain/Errors`, `ResponseInterpreter.php` | `tests/Application/ResponseInterpreterTest.php` |

Full inventory with counts: [docs/verification.md](docs/verification.md).

## Configuration

`Argos\Client\ArgosConfig` (all named arguments):

| Option | Default | Description |
| --- | --- | --- |
| `apiKey` | required | Sent as `X-API-Key` |
| `environmentId` | `null` | Sent as `X-Environment-ID`; detected when absent |
| `baseUrl` | `https://api.argossecops.com` | Gateway base URL |
| `timeout` | `30` | cURL timeout (seconds) |
| `maxRetries` | `3` | Retries for 5xx and cURL errors |
| `retryStrategy` | `exponential` | `none` / `linear` / `exponential` |
| `retryBaseDelay` | `100` | Base backoff (ms) |
| `retryMaxDelay` | `5000` | Backoff cap (ms) |
| `retryJitter` | `true` | 50–100 % jitter |
| `circuitBreakerThreshold` | `5` | Consecutive failures before opening |
| `circuitBreakerTimeout` | `60` | Open duration (seconds) |
| `maxQueueSize` | `1000` | Queue bound; oldest dropped when full |
| `batchSize` | `50` | Flush when this many events are queued |
| `blocklistCacheTTL` | `60` | Blocklist cache TTL (seconds) |
| `specCacheTTL` | `3600` | OpenAPI document cache TTL (seconds) |
| `autoBlockOnBlock` | `false` | Block the event IP locally + via API on BLOCK |
| `autoBlockTTL` | `3600` | Accepted for compatibility; see limits |
| `trustedProxies` | `[]` | CIDRs allowed to supply `X-Forwarded-For` |

`flushInterval` exists for parity with other SDKs but PHP has no background
timer; see [docs/limits.md](docs/limits.md).

## OpenAPI validation

The document is fetched from `/api/v1/spec` lazily on the first ingest that
carries `event.method` + `event.path`, then cached for `specCacheTTL`. The
result is attached to `metadata.sdk_validation` and **never blocks ingestion**.

| `type` | Severity | When |
| --- | --- | --- |
| `UNKNOWN_ROUTE` | 80 | No path/method match |
| `MISSING_PARAM` | 60 | Required query/header parameter missing |
| `INVALID_BODY` | 50 | Invalid JSON or missing required body field |
| `TYPE_MISMATCH` | 30 | Value has the wrong type |

## Limits

See [docs/limits.md](docs/limits.md). Highlights:

- PHP has no background thread: `async` queues until `batchSize`, an explicit
  `flushQueue()`, or the shutdown hook.
- Construction performs environment auto-detection synchronously when
  `environmentId` is not configured.
- `flushInterval` and `autoBlockTTL` are accepted but not used.
- Laravel/WordPress middleware are unit-tested against framework-shaped
  requests/stubs, not a full framework install.

## Documentation

- [docs/architecture.md](docs/architecture.md)
- [docs/verification.md](docs/verification.md)
- [docs/benchmarks.md](docs/benchmarks.md)
- [docs/limits.md](docs/limits.md)

## Release

Packagist publishes each Git tag through its GitHub integration. The release
workflow runs only on `v*` tags (never on a pull request), checks that the tag
matches `composer.json`, and creates the GitHub Release:

```bash
git tag -a v1.2.0 -m "v1.2.0" && git push origin v1.2.0
```

## License

MIT. See [LICENSE](LICENSE). Copyright (C) 2026 Argos-Security <contact@argossecops.com>.
