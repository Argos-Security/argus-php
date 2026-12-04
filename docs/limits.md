# Limits

Honest boundaries. Each item is a deliberate trade-off or a known gap.

## Event contract

- Flat events get defaults: `type = custom`, `method = POST`, `path = /`,
  `timestamp = now`. A gateway that validates per-type HTTP semantics will need
  callers to supply them.
- **`actor.ip` is mandatory.** Without `actor.ip`, `ip_address`, `ip` or
  `metadata.client_ip` the SDK throws `ArgosValidationError` before sending.
  This mirrors `event.go`.
- Unmapped flat fields are preserved as JSON in `data.body`; they are not
  promoted to typed v2 fields.
- `data.query`/`data.headers` are encoded as JSON objects (empty maps become
  `{}`), matching the wire shape the gateway expects.

## PHP runtime

- **No background threads.** `mode: 'async'` only queues. Flushing happens when
  `batchSize` is reached, on `flushQueue()`, or via the shutdown hook
  (`register_shutdown_function`). `flushInterval` is accepted for parity and is
  not used.
- **Per-request bootstrap.** With no `environmentId`, construction performs a
  blocking `GET /api/v1/me` on every process/request. Set `environmentId`
  explicitly in production. The OpenAPI document is fetched lazily and cached
  for `specCacheTTL` in that process only; FPM workers each fetch once.
- A fatal error or `exit` before the shutdown hook can drop queued events.
- The blocklist cache is in-process and in-memory; there is no cross-worker
  invalidation.
- `autoBlockTTL` is accepted but not transmitted; server-side expiry is
  authoritative. The local cache uses `blocklistCacheTTL`.

## Transport

- Every cURL failure is wrapped as `ArgosTimeoutError`; DNS/connection errors are
  not distinguished from timeouts.
- 429 `Retry-After` is not parsed by the cURL adapter, so
  `ArgosRateLimitError::$retryAfter` is `null` in that path. 429 is not
  retried.
- Retries apply to 5xx and cURL errors only. 4xx flow through.
- The circuit breaker counts consecutive failures and resets on success or after
  `circuitBreakerTimeout`; there is no half-open probe budget.

## OpenAPI validation

- Advisory only; results go to `metadata.sdk_validation` and never block.
- Request-only; response schemas are ignored.
- `allOf` / `oneOf` / `anyOf` / `not` are not evaluated; path-level parameters
  are not merged.
- A failed refresh defers the next attempt by 5 minutes.

## Middleware

- Laravel/WordPress are unit-tested with framework-shaped requests and function
  stubs, not a full framework install. Behaviour can differ across framework
  major versions.
- WordPress `shouldSkip` treats admin/REST/AJAX requests specially; the local
  transient blocklist is not shared with the Argos dashboard.
- Plain PHP reads `php://input`; a framework that already consumed the stream
  will yield an empty body.
- Middlewares fail open on SDK errors by design.

## Packaging

- Private package: not published to Packagist. `composer require
  argossecops/argos-sdk` from the public registry is not supported.
- Dev dependencies pull in Laravel and its advisory surface; only runtime
  `require` is `ext-json` + `ext-curl`.
- No static analyser is configured; `php -l` catches syntax only.
