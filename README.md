# Argus Security SDK - PHP

A production-grade PHP SDK for integrating Argus security services into your application.

## Features

- **Security at AI Speed**: Real-time threat detection for PHP applications.
- **Zero Latency**: Asynchronous event ingestion via cURL and local queuing.
- **Hybrid Security Model**: Flexible async ingestion or synchronous verdict enforcement.
- **Production Grade**: Circuit breaker and retry logic built into the core client.
- **Zero Dependencies**: Lightweight implementation using only native PHP cURL.

## Installation

```bash
composer require argus-sdk/argus-php
```

## Quick Start

### Manual Integration

```php
use Argus\Client\ArgusClient;
use Argus\Client\ArgusConfig;

// Initialize config
$config = new ArgusConfig(
    apiKey: 'your-api-key',
);

// Initialize client
$client = new ArgusClient($config);

// Ingest an event
$event = $client->ingest([
    'event_type' => 'login',
    'user_id' => 'user123',
    'ip_address' => '192.168.1.1',
    'status' => 'success'
]);

// Get decision
$decision = $client->getDecision($event->id);

if ($decision->verdict === 'block') {
    echo "Blocked: " . $decision->reason;
} else {
    echo "Allowed";
}
```

## Middleware Integration

### Laravel

Register the middleware in `app/Http/Kernel.php` or your routes:

```php
// In app/Http/Kernel.php
protected $middleware = [
    // ...
    \Argus\Middleware\Laravel\ArgusMiddleware::class,
];
```

Or register the service provider:

```php
// In config/app.php
'providers' => [
    // ...
    \Argus\Middleware\Laravel\ArgusServiceProvider::class,
],
```

Then configure in `config/argus.php`:

```php
return [
    'api_key' => env('ARGUS_API_KEY'),
    'mode' => env('ARGUS_MODE', 'async'),
    'exclude_paths' => ['/health', '/api/health'],
];
```

### Plain PHP

```php
use Argus\Client\ArgusClient;
use Argus\Client\ArgusConfig;
use Argus\Middleware\PlainPHP\ArgusMiddleware;

$config = new ArgusConfig('your-api-key');
$client = new ArgusClient($config);

$middleware = new ArgusMiddleware($client, [
    'mode' => 'async',
    'exclude_paths' => ['/health'],
]);

// Apply to request
$middleware->handle($_SERVER['REQUEST_URI'], function($uri) {
    // Your route handling
});
```

## Configuration Options

| Option | Type | Default | Description |
|--------|------|---------|-------------|
| `apiKey` | string | (required) | Your Argus API Key |
| `timeout` | int | `30000` | Request timeout in ms |
| `maxRetries` | int | `3` | Maximum retry attempts |
| `circuitBreakerThreshold` | int | `5` | Failures before circuit opens |
| `circuitBreakerTimeout` | int | `60000` | Circuit reset timeout in ms |
| `debug` | bool | `false` | Enable debug logging |

## Error Handling

```php
use Argus\Errors\ArgusError;
use Argus\Errors\ArgusAuthenticationError;
use Argus\Errors\ArgusRateLimitError;
use Argus\Errors\ArgusCircuitOpenError;

try {
    $event = $client->ingest([...]);
} catch (ArgusAuthenticationError $e) {
    echo "Invalid API key";
} catch (ArgusRateLimitError $e) {
    echo "Rate limited, retry after " . $e->retryAfter . "s";
} catch (ArgusCircuitOpenError $e) {
    echo "Service unavailable";
} catch (ArgusError $e) {
    echo "Error: " . $e->getMessage();
}
```

## License

MIT
