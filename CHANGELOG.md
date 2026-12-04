# Changelog

All notable changes to `argossecops/argos-sdk` are documented here.
This project follows [Semantic Versioning](https://semver.org/).

## [1.2.1] - 2026-12-04

### Changed

- Packagist package name is `argossecops/argos-sdk`. The previous
  `argossecops/argos-php` name was never submitted.

## [1.2.0] - 2026-12-03

### Added

- **Contract normalisation**: flat events (`{ event_type, user_id, … }`) are
  converted into the strict v2 payload required by the ingestion parser
  (`event.type/method/path`, `actor.ip`). Impossible payloads are rejected
  client-side with `ArgosValidationError` naming the missing field.
- `MISSING_PARAM` validation for required query/header parameters, and local
  `$ref` support in the OpenAPI validator.
- PHPUnit suite (120 tests): domain, use cases, client facade, all three
  middlewares, and a strict mock of the real ingestion parser.
- Micro-benchmarks (`bench/run.php`) and a hermetic PHP mock gateway
  (`scripts/mock_gateway.php`).
- `docs/architecture.md`, `docs/verification.md`, `docs/benchmarks.md`,
  `docs/limits.md`, `LICENSE`, `CHANGELOG.md`, `.gitignore`.
- Injectable ports on the legacy `Argos\Client\ArgosClient` facade and on the
  Laravel/WordPress middlewares, so they can be tested without a network.

### Fixed

- RFC3339 timestamps with a `Z` suffix were rejected by metadata validation.
- Empty OpenAPI operation objects were treated as "method not allowed".
- Ingest no longer ignores 5xx when feeding the circuit breaker.
- Batch responses with non-array events no longer raise a TypeError; batch
  auto-blocking now matches single-event behaviour.
- Batch event IDs and payloads map safely; cache TTL and circuit-breaker reset
  are driven by a `Clock` port instead of wall-clock calls.
- WordPress header lookup used upper-case keys, so identity/content-length and
  AJAX detection never matched; keys are normalised to lower case.
- WordPress middleware ignored `blocklist_check` in plain-PHP mode and carried
  no trusted-proxy configuration.
- Laravel middleware now honours excluded paths with a leading slash, uses the
  proxy-derived IP (not the spoofable request IP), returns async verdict
  headers, and builds its 403 response without the Laravel response factory.
- `src/index.php` autoload path pointed at `src/vendor`, not the repository
  `vendor` directory.
- `test_server.php` called non-existent validator accessors and passed the base
  URL as the environment id; it is now a working `php -S` router.
- `urlencode` → `rawurlencode` for blocklist IDs (matches other SDKs).
- Spec loading is lazy on first use instead of a blocking fetch on every
  request bootstrap.

### Changed

- Version set to `1.2.0` in `composer.json`.
- CI runs `composer validate`, `php -l`, PHPUnit on PHP 8.2/8.3/8.4 and a
  hermetic plain-PHP integration test.
- Release workflow runs on tags only and creates a GitHub Release. Nothing is
  published to Packagist or any registry.
- Removed the outdated Packagist notification workflow.

## [1.1.6] - 2026-05-21

- Previous state (middleware, spec validation, retries, circuit breaker,
  blocklist cache).
