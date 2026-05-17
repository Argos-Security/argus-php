# 🛡️ argos SDK for PHP

[![Latest Version on Packagist](https://img.shields.io/packagist/v/argos-sdk/argos-php.svg?style=flat-square)](https://packagist.org/packages/argos-sdk/argos-php)
[![Total Downloads](https://img.shields.io/packagist/dt/argos-sdk/argos-php.svg?style=flat-square)](https://packagist.org/packages/argos-sdk/argos-php)
[![License: MIT](https://img.shields.io/badge/License-MIT-yellow.svg)](https://opensource.org/licenses/MIT)

**argos** is a production-grade security SDK for PHP, designed for real-time threat detection, fraud prevention, and automated response. It monitors incoming requests, scores risk using advanced ML models, and enables you to block threats instantly.

---

## ✨ Key Features

- **🚀 High Leverage**: Zero-config initialization with `initialize()` for environment auto-detection.
- **⚡ Smart Batching**: Automatic event queuing and background flushing via shutdown hooks.
- **🛡️ Framework First**: Native support for **Laravel, WordPress**, and **Plain PHP** applications.
- **🔄 Resilience Built-in**: Circuit breakers, exponential backoff, and TTL-based blocklist caching.
- **🧩 Deep Locality**: Centralized IP extraction and packet normalization.

---

## 📦 Installation

```bash
composer require argos-sdk/argos-php
```

---

## 🚀 Quick Start

### 1. Basic Ingestion
The simplest way to start monitoring events.

```php
use Argos\Client\ArgosClient;
use Argos\Client\ArgosConfig;

$config = new ArgosConfig(
    apiKey: 'your-api-key',
    autoBlockOnBlock: true
);

$client = new ArgosClient($config);
$client->initialize(); // Auto-detects environment ID

// Ingest an event
$client->ingest([
    'event_type' => 'login',
    'user_id' => 'user_123',
    'status' => 'success'
]);
```

### 2. Using Middleware (The Recommended Way)
Drop argos into your application for instant protection.

#### Laravel Example
Register the middleware in your `Kernel.php` or route files:

```php
// In a route group
Route::middleware([\Argos\Middleware\Laravel\ArgosMiddleware::class])->group(function () {
    Route::get('/secure-data', function () {
        return response()->json(['message' => 'Secure!']);
    });
});
```

#### Plain PHP Example
```php
$middleware = new \Argos\Middleware\PlainPHP\ArgosMiddleware($client);
$middleware->run(function() {
    // Your application logic here
    echo "Processing request...";
});
```

---

## 🛠️ Middleware Support

| Platform | Middleware / Plugin |
|----------|---------------------|
| **Laravel** | `Argos\Middleware\Laravel\ArgosMiddleware` |
| **WordPress** | `Argos\Middleware\WordPress\ArgosMiddleware` |
| **Plain PHP** | `Argos\Middleware\PlainPHP\ArgosMiddleware` |

---

## ⚙️ Configuration Options

| Option | Default | Description |
|--------|---------|-------------|
| `apiKey` | Required | Your Argos API key. |
| `environmentId` | Auto | Set manually or let `initialize()` detect it. |
| `autoBlockOnBlock` | `false` | Automatically block IPs that return a BLOCK verdict. |
| `flushInterval` | `5s` | Interval for automatic background event flushing. |
| `batchSize` | `50` | Max events per batch flush. |
| `blocklistCacheTTL` | `60s` | TTL for in-memory blocklist check cache. |
| `timeout` | `30s` | Request timeout for API calls. |

---

## 🎮 Demo: Test server

A working PHP demo lives in [`test_server.php`](test_server.php) — a minimal HTTP server protected by Argos middleware.

### Run it

```bash
composer install
ARGOS_API_KEY=your_key php test_server.php
```

The server listens on port `8003` by default. Try:

```bash
# Allowed
curl http://localhost:8003/

# Blocked — XSS payload in body
curl -X POST http://localhost:8003/api/echo \
  -H "Content-Type: application/json" \
  -d '{"text": "<script>alert(\"xss\")</script>"}'
# → HTTP 403 with X-Argos-Verdict: BLOCK

# OpenAPI spec validator status
curl http://localhost:8003/api/argos/spec-status

# Manually run a spec validation
curl -X POST http://localhost:8003/api/argos/validate \
  -H "content-type: application/json" \
  -d '{"method":"POST","path":"/api/todos","body":"{\"text\":\"hi\"}"}'
```

### 🧠 OpenAPI Spec Validation

The SDK fetches your OpenAPI document from `/api/v1/spec` on startup and
caches it for 1 hour. Every outbound `ingest()` call is validated locally
against the spec; the result is attached to the event's metadata under
`sdk_validation`.

Violation taxonomy (matches all other Argos SDKs):

| `type` | Severity | When |
|---|---|---|
| `UNKNOWN_ROUTE` | 80 | No path in the spec matches `method + path` |
| `MISSING_PARAM` | 60 | Required parameter missing |
| `INVALID_BODY` | 50 | Body fails JSON schema |
| `TYPE_MISMATCH` | 30 | Path/query param type check fails |

Validation **never blocks** ingestion — any error during fetch/parse/validate
is logged and the event is sent unmodified.

---

## 🤝 Contributing

We welcome contributions! Please see our [CONTRIBUTORS.md](./CONTRIBUTORS.md) for our coding philosophy and standards.

To run the test suite:
```bash
vendor/bin/phpunit
```

---

## 📄 License

This project is licensed under the MIT License - see the [LICENSE](LICENSE) file for details.

*Copyright © 2026 Tachyonix Security. All rights reserved.*