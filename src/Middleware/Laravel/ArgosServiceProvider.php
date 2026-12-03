<?php

namespace Argos\Middleware\Laravel;

use Illuminate\Support\ServiceProvider;
use Argos\Client\ArgosClient;
use Argos\Client\ArgosConfig;

class ArgosServiceProvider extends ServiceProvider
{
    public function register(): void
    {
        $this->mergeConfigFrom(
            __DIR__ . '/config/argos.php',
            'argos'
        );

        $this->app->singleton(ArgosClient::class, function ($app) {
            $config = $app['config']['argos'];
            
            $clientConfig = new ArgosConfig(
                apiKey: $config['api_key'] ?? '',
                environmentId: $config['environment_id'] ?? null,
                baseUrl: $config['base_url'] ?? 'https://api.argossecops.com',
                timeout: $config['timeout'] ?? 30,
                maxRetries: $config['max_retries'] ?? 3,
                circuitBreakerThreshold: $config['circuit_breaker_threshold'] ?? 5,
                circuitBreakerTimeout: $config['circuit_breaker_timeout'] ?? 60,
                maxQueueSize: $config['max_queue_size'] ?? 1000,
                specCacheTTL: $config['spec_cache_ttl'] ?? 3600,
                debug: $config['debug'] ?? false,
            );

            return new ArgosClient($clientConfig);
        });

        $this->app->singleton(ArgosMiddleware::class, function ($app) {
            return new ArgosMiddleware(
                $app['config']['argos']['middleware'] ?? [],
                $app->make(ArgosClient::class),
            );
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/config/argos.php' => config_path('argos.php'),
        ], 'argos-config');
    }
}
