<?php

return [
    'api_key' => env('ARGOS_API_KEY', ''),
    'base_url' => env('ARGOS_BASE_URL', 'https://api.argossecops.com'),
    'timeout' => env('ARGOS_TIMEOUT', 30),
    'max_retries' => env('ARGOS_MAX_RETRIES', 3),
    'circuit_breaker_threshold' => env('ARGOS_CIRCUIT_BREAKER_THRESHOLD', 5),
    'circuit_breaker_timeout' => env('ARGOS_CIRCUIT_BREAKER_TIMEOUT', 60),
    'max_queue_size' => env('ARGOS_MAX_QUEUE_SIZE', 1000),
    'spec_cache_ttl' => env('ARGOS_SPEC_CACHE_TTL', 3600),
    'debug' => env('ARGOS_DEBUG', false),

    'middleware' => [
        'mode' => env('ARGOS_MIDDLEWARE_MODE', 'sync'),
        'exclude_paths' => [
            '/health',
            '/api/health',
        ],
        'include_headers' => true,
        'identity_header' => 'x-user-id',
        'blocklist_check' => true,
    ],
];