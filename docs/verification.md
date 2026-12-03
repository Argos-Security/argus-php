# Verification

Claim → implementation → test. Run:

```bash
composer install
composer validate --strict --no-check-version
composer lint
composer test
php examples/quickstart.php     # with scripts/mock_gateway.php running
```

## Suite

| Area | Test files | Tests |
| --- | ---: | ---: |
| Domain (models, normalisation, validation, resilience) | 5 | 51 |
| Application (use cases, services) | 4 | 31 |
| Client façade + IP utils | 2 | 13 |
| Contract (strict parser) | 1 | 12 |
| Middleware (Laravel, WordPress, plain PHP) | 3 | 13 |
| **Total** | **15** | **120** |

`composer test` on this revision: **OK (120 tests, 511 assertions)**.

## Claim inventory

| # | Claim | Implementation | Test(s) |
| --- | --- | --- | --- |
| 1 | `initialize()` auto-detects environment via `GET /api/v1/me` | `DetectEnvironment.php`, `Composition/ArgosClient.php` | `Client/ClientTest.php` › initializeDetectsEnvironment |
| 2 | `POST /api/v1/ingest` `{payload, metadata}` | `IngestEvent.php` | `Contract/IngestContractTest.php`, `Application/IngestTest.php` |
| 3 | `X-API-Key` + `X-Environment-ID`, never `Authorization` | `CurlTransport::buildHeaders` | `Contract/IngestContractTest.php` (2) |
| 4 | Strict v2 parser contract (400 on missing fields) | `EventNormalizer`, strict mock | `Contract/IngestContractTest.php` (4) |
| 5 | Flat event normalisation with defaults | `EventNormalizer::normalizePayload` | `Domain/EventNormalizerTest.php` (9 payload cases) |
| 6 | Impossible event rejected client-side with field name | `EventNormalizer` | `Domain/EventNormalizerTest.php`, `Contract/IngestContractTest.php` |
| 7 | `403 BLOCK` surfaced as block | `ResponseInterpreter::interpretIngest` | `Contract/IngestContractTest.php`, `Application/ResponseInterpreterTest.php` |
| 8 | Auto-block writes cache and calls API | `IngestEvent`, `IngestBatch` | `Contract/IngestContractTest.php` (2), `Application/IngestTest.php` |
| 9 | Batch normalises every packet and maps events | `IngestBatch.php` | `Application/IngestTest.php` (2) |
| 10 | Batching + shutdown flush | `EventQueue.php`, `Composition/ArgosClient::close` | `Application/UseCasesTest.php`, `Client/ClientTest.php` |
| 11 | Laravel middleware: allow/block/403/excludes/async | `Middleware/Laravel/ArgosMiddleware.php` | `Middleware/LaravelMiddlewareTest.php` (5) |
| 12 | WordPress middleware: local blocklist, async, excludes | `Middleware/WordPress/ArgosMiddleware.php` | `Middleware/WordPressMiddlewareTest.php` (4) |
| 13 | Plain-PHP middleware: allow/block/async/excludes | `Middleware/PlainPHP/ArgosMiddleware.php` | `Middleware/PlainPhpMiddlewareTest.php` (4) + fixture subprocess |
| 14 | Circuit breaker opens/resets/fails open | `CircuitBreaker.php` | `Domain/ResilienceTest.php` (4), `Application/UseCasesTest.php`, `IngestTest.php` |
| 15 | Exponential/linear/none retry, cap, jitter | `RetryCalculator.php` | `Domain/ResilienceTest.php` (5) |
| 16 | TTL blocklist cache with injectable clock | `BlocklistCache.php` | `Domain/ResilienceTest.php` (3), `Application/UseCasesTest.php` |
| 17 | Blocklist check/block/unblock/list | `CheckAccess`, `BlockEntity` | `Application/UseCasesTest.php` (5) |
| 18 | Decision + health | `GetDecision`, `HealthCheck` | `Application/UseCasesTest.php` (2) |
| 19 | OpenAPI cache, fail-open, 5-min backoff | `SpecValidationService` | `Application/SpecValidationServiceTest.php` (6) |
| 20 | Four violation types + `$ref` | `OpenApiValidator`, `OpenApiSpec` | `Domain/OpenApiTest.php` (10) |
| 21 | Metadata rules | `MetadataValidator` | `Domain/MetadataValidatorTest.php` (9) |
| 22 | Trusted-proxy IP extraction, IPv4/IPv6 CIDR | `IpUtils` | `Client/IpUtilsTest.php` (6) |
| 23 | 401/403/429/5xx error taxonomy | `ResponseInterpreter` | `Application/ResponseInterpreterTest.php` (8) |
| 24 | Legacy façade maps config and delegates | `Client/ArgosClient.php` | `Client/ClientTest.php` (7) |
| 25 | Version/release metadata | `composer.json` | `composer validate`, release workflow tag check |

## Toolchain

`composer.json` pins `config.platform.php` to **8.2** (the lowest CI runtime),
so `composer.lock` is generated for that version and installs unchanged on PHP
8.2–8.4. Do not regenerate the lock with the platform override removed; a lock
built on a newer PHP can pull dev packages (for example `symfony/*` 8.x) that
refuse to install on 8.2/8.3.

## Integration

`test-apps/plain` runs against `scripts/mock_gateway.php` (strict v2 parser,
400 on missing fields, 403 + BLOCK on XSS). Result on this revision:

```text
[php/plain]  /=✓ 200  /api/todos=✓ 200  POST=✓ 200
[php/plain] BLOCK=✓ status=403 verdict='block' (ip=198.51.100.157)
```

## Not covered

- A real Laravel/WordPress installation (framework-shaped requests and function
  stubs are used instead).
- Live gateway credentials / ML scoring.
- PHP 8.0/8.1 runtime (CI runs 8.2–8.4; code avoids newer syntax but is not
  executed there).
- Static analysis (no PHPStan level configured yet).
- 429 `Retry-After` parsing on the cURL adapter (see limits).
