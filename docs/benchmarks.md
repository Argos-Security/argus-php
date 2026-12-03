# Benchmarks

Measured, not estimated. Reproduce with:

```bash
composer install
php bench/run.php
```

Harness: [`bench/run.php`](../bench/run.php). In-memory ports (no network, no
sleeps), warm-up, 5 samples, median.

## Machine

| | |
| --- | --- |
| CPU | AMD Ryzen 7 7435HS (16 threads) |
| OS | Linux 7.3.6-zen1-1-zen |
| PHP | 8.5.13 (NTS) |
| Date | 2026-12-03 |

## Results

| Benchmark | Iterations | µs/op | ops/sec |
| --- | ---: | ---: | ---: |
| `BlocklistCache::get()` cache hit | 1,000,000 | 0.1148 | 8,710,000 |
| `CheckAccess::isIpBlocked()` cached decision | 200,000 | 0.1913 | 5,230,000 |
| `IngestEvent::execute()` end-to-end, in-memory transport | 10,000 | 7.9676 | 125,500 |
| `EventNormalizer` + `MetadataValidator` | 300,000 | 0.6406 | 1,560,000 |
| `IpUtils::extractClientIp()` | 500,000 | 0.9204 | 1,086,000 |
| Plain-PHP middleware allow path | 5,000 | 19.5137 | 51,200 |

## How to read this

- **Cache hit** is ~0.11 µs, far below the claimed sub-millisecond bound. The
  expiry path is tested in `tests/Domain/ResilienceTest.php`.
- **Cached access decision** includes the method call and array copy.
- **End-to-end ingest** includes metadata + payload normalisation, validation,
  response interpretation and `Event` construction. Spec validation is inactive
  (the fake source returns null), and there is no network.
- **Middleware allow path** includes request extraction from `$_SERVER`, the
  cached blocklist lookup, payload construction, the client ingest, headers and
  the downstream callback. It does **not** include PHP-FPM bootstrap,
  environment auto-detection (`GET /api/v1/me`) or the lazy OpenAPI fetch, which
  happen once per process/request and are dominated by network latency.

## Caveats

- Micro-benchmarks on an idle developer machine; they bound SDK overhead only.
- Network RTT and ML scoring dominate real deployments (typically 1–50 ms).
- PHP version and CPU change these numbers. Re-run before quoting them.
