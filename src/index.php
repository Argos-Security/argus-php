<?php

require_once __DIR__ . '/vendor/autoload.php';

use Jidar\Client\JidarClient;
use Jidar\Client\Config;
use Jidar\Models\Event;
use Jidar\Models\Decision;
use Jidar\Errors\JidarError;
use Jidar\Errors\JidarAuthenticationError;
use Jidar\Errors\JidarRateLimitError;
use Jidar\Errors\JidarCircuitOpenError;
use Jidar\Middleware\Laravel\JidarMiddleware as LaravelJidarMiddleware;
use Jidar\Middleware\PlainPHP\JidarMiddleware as PlainPHPJidarMiddleware;

return [
    'JidarClient' => JidarClient::class,
    'Config' => Config::class,
    'Event' => Event::class,
    'Decision' => Decision::class,
    'JidarError' => JidarError::class,
    'JidarAuthenticationError' => JidarAuthenticationError::class,
    'JidarRateLimitError' => JidarRateLimitError::class,
    'JidarCircuitOpenError' => JidarCircuitOpenError::class,
    'LaravelJidarMiddleware' => LaravelJidarMiddleware::class,
    'PlainPHPJidarMiddleware' => PlainPHPJidarMiddleware::class,
];
