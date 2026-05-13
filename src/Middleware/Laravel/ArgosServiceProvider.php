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
                baseUrl: $config['base_url'] ?? 'http://localhost:7656',
                timeout: $config['timeout'] ?? 30,
                maxRetries: $config['max_retries'] ?? 3,
                circuitBreakerThreshold: $config['circuit_breaker_threshold'] ?? 5,
                circuitBreakerTimeout: $config['circuit_breaker_timeout'] ?? 60,
                maxQueueSize: $config['max_queue_size'] ?? 1000,
                debug: $config['debug'] ?? false,
            );

            return new ArgosClient($clientConfig);
        });

        $this->app->singleton(ArgosMiddleware::class, function ($app) {
            return new ArgosMiddleware($app['config']['argos']['middleware'] ?? []);
        });
    }

    public function boot(): void
    {
        $this->publishes([
            __DIR__ . '/config/argos.php' => config_path('argos.php'),
        ], 'argos-config');
    }
}
