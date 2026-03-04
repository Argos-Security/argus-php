<?php

return [
    'api_key' => env('JIDAR_API_KEY', ''),
    'base_url' => env('JIDAR_BASE_URL', 'https://api.jidar.io'),
    'timeout' => env('JIDAR_TIMEOUT', 30),
    'max_retries' => env('JIDAR_MAX_RETRIES', 3),
    'circuit_breaker_threshold' => env('JIDAR_CIRCUIT_BREAKER_THRESHOLD', 5),
    'circuit_breaker_timeout' => env('JIDAR_CIRCUIT_BREAKER_TIMEOUT', 60),
    'max_queue_size' => env('JIDAR_MAX_QUEUE_SIZE', 1000),
    'debug' => env('JIDAR_DEBUG', false),
    
    'middleware' => [
        'mode' => env('JIDAR_MIDDLEWARE_MODE', 'sync'),
        'exclude_paths' => [
            '/health',
            '/api/health',
        ],
        'include_headers' => true,
        'identity_header' => 'x-user-id',
        'blocklist_check' => true,
    ],
];
