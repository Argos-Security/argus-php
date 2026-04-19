<?php

namespace Jidar\Middleware\Laravel;

use Illuminate\Support\ServiceProvider;
use Jidar\Client\JidarClient;
use Jidar\Client\Config;

class JidarServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/config/jidar.php',
            'jidar'
        );

        $this->app->singleton(JidarClient::class, function ($app) {
            $config = $app['config']['jidar'];
            
            $clientConfig = new Config(
                apiKey: $config['api_key'] ?? '',
                environmentId: $config['environment_id'] ?? null,
                baseUrl: $config['base_url'] ?? 'http://localhost:7656',
                timeout: $config['timeout'] ?? 30,
                maxRetries: $config['max_retries'] ?? 3,
                circuitBreakerThreshold: $config['circuit_breaker_threshold'] ?? 5,
                circuitBreakerTimeout: $config['circuit_breaker_timeout'] ?? 60,
                maxQueueSize: $config['max_queue_size'] ?? 1000,
                debug: $config['debug'] ?? false,
            );

            return new JidarClient($clientConfig);
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/config/jidar.php' => config_path('jidar.php'),
        ], 'jidar-config');
    }
}
