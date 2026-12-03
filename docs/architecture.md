# Architecture

## Shape

Hexagonal (ports & adapters). `Domain` is pure; every I/O effect goes through an
injected port `Ports\Outbound\*`. `Composition\ArgosClient` is the only place
that wires concrete adapters.

```
src/
├── Domain/            pure logic
│   ├── Configuration/ ArgosConfig (typed properties)
│   ├── Models/        Event, Decision, Verdict, BlockStatus, BlocklistEntry
│   ├── Events/        metadata + payload normalisation (v2 contract)
│   ├── Validation/    metadata rules, OpenAPI parser/validator
│   ├── Resilience/    CircuitBreaker, RetryCalculator
│   └── Caching/       TTL blocklist cache
├── Ports/Outbound/    Transport, SpecSource, Clock, Diagnostics
├── Application/
│   ├── UseCases/      ingest, batch, queue, access, blocklist, decision, health
│   └── Services/      response interpretation, OpenAPI cache/validation
├── Adapters/Http/     cURL transport, spec source
├── Client/            backwards-compatible facade + ArgosConfig
├── Composition/       composition root
├── Middleware/        Laravel, WordPress, PlainPHP
└── argos-wordpress/   plugin bootstrap
```

`Client\ArgosClient` is kept as a stable façade; it maps the legacy config to
`Domain\Configuration\ArgosConfig` and forwards every call to
`Composition\ArgosClient`. Optional port arguments exist for tests and for
hosts that provide their own transport.

## Ingest flow

```
middleware / caller
   │  flat event + metadata
   ▼
EventNormalizer::normalize         env_id, client_ip, externalID, userAgent
   │
   ▼
MetadataValidator::validate        UUID / IP / RFC3339 / lengths ──► ArgosValidationError
   │
   ▼
EventNormalizer::normalizePayload  flat → v2 or validate v2 ────────► ArgosValidationError
   │
   ▼
SpecValidationService::validate    lazy fetch + 1 h cache → metadata.sdk_validation
   │
   ▼
CircuitBreaker + CurlTransport
   │  POST /api/v1/ingest  { payload, metadata }
   │  X-API-Key, X-Environment-ID
   ▼
ResponseInterpreter::interpretIngest  2xx or 403 → array; 401/403/429/5xx → typed errors
   │
   ▼
Event  ──► optional auto-block (local cache + POST /admin/blocklist)
```

Decisions:

- **403 on ingest is a verdict.** It is parsed into an `Event`; callers branch
  on `signal`.
- **Fail open.** Middlewares catch every SDK error and call downstream. Input
  validation and an open circuit are the only hard failures.
- **Headers, not query strings.** `X-API-Key` / `X-Environment-ID`; no
  `Authorization`.
- **No background thread.** `async` enqueues; the queue flushes at `batchSize`,
  on `flushQueue()`, or via `register_shutdown_function([$client, 'close'])`.

## PHP lifetime

A typical PHP request bootstraps the SDK per request. Construction performs
environment auto-detection synchronously (one `GET /api/v1/me`) only when
`environmentId` is absent. The OpenAPI document is loaded lazily on the first
ingest with route information, then cached in that process for
`specCacheTTL`. There is no shared memory between processes, so both caches are
per-request in FPM. Configure `environmentId` explicitly to avoid the detection
call.

## Middlewares

- **Laravel**: reads `Illuminate\Http\Request`, computes the proxy-aware IP,
  builds a v2 payload, optionally queues (`mode=async`), and returns a 403 JSON
  response on block. The 403 is built with `Illuminate\Http\Response`, so the
  class is unit-testable without the response factory. Container resolution is
  the default; a client can be injected.
- **WordPress**: hooks `init`/`wp_loaded`, keeps a local transient blocklist,
  consults the Argos blocklist, and stores the last verdict. Header keys are
  normalised to lower case. A client can be injected for tests.
- **Plain PHP**: reads `$_SERVER`/`php://input`, runs the same pipeline, and
  exits with a 403 JSON body on block. `blocklist_check`, `include_headers`,
  `include_body` and `mode` are honoured.

## Build and tests

No build step. `composer lint` runs `php -l` over `src/` and `tests/`.
`composer test` runs PHPUnit 9 with `tests/bootstrap.php` (autoload +
WordPress function stubs). The strict parser mock lives in
`tests/Support/StrictIngestService.php`; the real gateway double used by
integration tests is `scripts/mock_gateway.php`.
