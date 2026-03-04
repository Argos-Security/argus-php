# Jidar Security SDK - PHP

A production-grade PHP SDK for integrating Jidar security services into your application.

## Features

- **Security at AI Speed**: Real-time threat detection for PHP applications.
- **Zero Latency**: Asynchronous event ingestion via cURL and local queuing.
- **Hybrid Security Model**: Flexible async ingestion or synchronous verdict enforcement.
- **Production Grade**: Circuit breaker and retry logic built into the core client.
- **Zero Dependencies**: Lightweight implementation using only native PHP cURL.

## Installation

```bash
composer require jidar/jidar-php
```

## Quick Start

### Manual Integration

```php
use Jidar\Client\JidarClient;
use Jidar\Client\Config;

// Initialize config
$config = new Config(
    apiKey: 'jidar_env_your_api_key',
    baseUrl: 'http://localhost:7656' // or your production URL
);

// Initialize client
$client = new JidarClient($config);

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
// In a controller or route
use Jidar\Middleware\Laravel\JidarMiddleware;

Route::middleware([JidarMiddleware::class . ':async'])->group(function () {
    Route::get('/protected', function (Request $request) {
        $decision = $request->attributes->get('jidar_decision');
        return response()->json(['verdict' => $decision?->verdict]);
    });
});
```

### Plain PHP

```php
use Jidar\Client\JidarClient;
use Jidar\Client\Config;
use Jidar\Middleware\PlainPHP\JidarMiddleware;

$config = new Config(apiKey: 'jidar_env_...');
$client = new JidarClient($config);
$middleware = new JidarMiddleware($client);

// Wrap your application logic
$middleware->handle($_SERVER, function($request) {
    // Your app logic here
    echo "Handling request...";
}, ['mode' => 'async']);
```

## Configuration Options

The `Config` class accepts the following parameters:

| Parameter | Type | Default | Description |
|-----------|------|---------|-------------|
| `apiKey` | string | (required) | Your Jidar API Key |
| `baseUrl` | string | `http://localhost:7656` | Jidar API base URL |
| `timeout` | int | `30` | Request timeout in seconds |
| `maxRetries` | int | `3` | Maximum retry attempts |
| `circuitBreakerThreshold` | int | `5` | Failures before circuit opens |
| `circuitBreakerTimeout` | int | `60` | Seconds before circuit resets |
| `maxQueueSize` | int | `1000` | Event queue size for async mode |

## Error Handling

```php
use Jidar\Errors\JidarError;
use Jidar\Errors\JidarAuthenticationError;
use Jidar\Errors\JidarRateLimitError;
use Jidar\Errors\JidarCircuitOpenError;

try {
    $event = $client->ingest([...]);
} catch (JidarAuthenticationError $e) {
    echo "Invalid API key: " . $e->getMessage();
} catch (JidarRateLimitError $e) {
    echo "Rate limited, retry after " . $e->retryAfter . "s";
} catch (JidarCircuitOpenError $e) {
    echo "Service unavailable (circuit open)";
} catch (JidarError $e) {
    echo "Error: " . $e->getMessage();
}
```

## Production Considerations

### High Throughput

Use the event queue for non-blocking event ingestion:

```php
// Queue events (non-blocking)
$client->queueEvent([
    'event_type' => 'page_view',
    'path' => '/home',
]);

// Flush the queue at the end of the request
$client->flushQueue();
```

## License

MIT
