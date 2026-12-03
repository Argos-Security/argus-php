<?php

require_once dirname(__DIR__) . '/vendor/autoload.php';

use Argos\Client\ArgosClient;
use Argos\Client\ArgosConfig;
use Argos\Models\Event;
use Argos\Models\Decision;
use Argos\Errors\ArgosError;
use Argos\Errors\ArgosAuthenticationError;
use Argos\Errors\ArgosRateLimitError;
use Argos\Errors\ArgosCircuitOpenError;
use Argos\Middleware\Laravel\ArgosMiddleware as LaravelArgosMiddleware;
use Argos\Middleware\PlainPHP\ArgosMiddleware as PlainPHPArgosMiddleware;
use Argos\Middleware\WordPress\ArgosMiddleware as WordPressArgosMiddleware;
use Argos\Middleware\WordPress\ArgosPlugin;

return [
    'ArgosClient' => ArgosClient::class,
    'Config' => ArgosConfig::class,
    'Event' => Event::class,
    'Decision' => Decision::class,
    'ArgosError' => ArgosError::class,
    'ArgosAuthenticationError' => ArgosAuthenticationError::class,
    'ArgosRateLimitError' => ArgosRateLimitError::class,
    'ArgosCircuitOpenError' => ArgosCircuitOpenError::class,
    'LaravelArgosMiddleware' => LaravelArgosMiddleware::class,
    'PlainPHPArgosMiddleware' => PlainPHPArgosMiddleware::class,
    'WordPressArgosMiddleware' => WordPressArgosMiddleware::class,
    'WordPressArgosPlugin' => ArgosPlugin::class,
];
