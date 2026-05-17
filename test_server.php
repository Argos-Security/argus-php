<?php
/**
 * Simple PHP server with Argos middleware
 */

require_once __DIR__ . '/vendor/autoload.php';

use Argos\Client\ArgosClient;
use Argos\Client\ArgosConfig;
use Argos\Middleware\PlainPHP\ArgosMiddleware;

// Config
$apiKey = 'jidar_env_491b41bcc413856f9429c22e6371adea';
$baseUrl = 'https://api.argossecops.com';
$port = 8003;

$config = new ArgosConfig($apiKey, $baseUrl);
$client = new ArgosClient($config);

// Use async mode to allow requests through (backend blocks in sync mode)
$middlewareConfig = [
    'mode' => 'async',
    'exclude_paths' => ['/health', '/api/health'],
    'include_headers' => true,
    'identity_header' => 'x-user-id',
    'blocklist_check' => false,
];

$middleware = new ArgosMiddleware($client, $middlewareConfig);

echo "Starting PHP test server on port $port\n";

// Simple HTTP server
$server = stream_socket_server("tcp://0.0.0.0:$port", $errno, $errstr);

if (!$server) {
    die("Failed to create server: $errstr\n");
}

while ($conn = @stream_socket_accept($server, 5)) {
    // Read request
    $request = '';
    while (($line = fgets($conn)) !== false) {
        $request .= $line;
        if ($line === "\r\n") break;
    }
    
    // Parse request line
    preg_match('/^(\w+)\s+(\S+)/', $request, $matches);
    $method = $matches[1] ?? 'GET';
    $path = $matches[2] ?? '/';
    
    // Set up globals for middleware
    $_SERVER['REQUEST_METHOD'] = $method;
    $_SERVER['REQUEST_URI'] = $path;
    $_SERVER['HTTP_HOST'] = "localhost:$port";
    $_SERVER['REMOTE_ADDR'] = '127.0.0.1';
    $_SERVER['HTTP_USER_AGENT'] = 'curl';
    
    // Route
    if ($path === '/health') {
        $response = "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n\r\n{\"status\":\"ok\"}";
    } elseif ($path === '/api/argos/spec-status' && $method === 'GET') {
        $sv = $client->getSpecValidator();
        $body = json_encode([
            'loaded'      => $sv->isLoaded(),
            'last_fetch'  => $sv->getLastFetch() ? gmdate('c', $sv->getLastFetch()) : null,
            'ttl_seconds' => $sv->getTtl(),
            'path_count'  => $sv->getPathCount(),
        ]);
        $response = "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n\r\n$body";
    } elseif ($path === '/api/argos/validate' && $method === 'POST') {
        $bodyText = '';
        while (!feof($conn)) {
            $chunk = fread($conn, 4096);
            if ($chunk === false || $chunk === '') break;
            $bodyText .= $chunk;
            if (strlen($chunk) < 4096) break;
        }
        $input = json_decode($bodyText, true) ?: [];
        $result = $client->getSpecValidator()->validate(
            $input['method'] ?? 'GET',
            $input['path']   ?? '/',
            [],
            [],
            $input['body']   ?? null
        );
        $body = json_encode($result ?? ['skipped' => true, 'reason' => 'spec not loaded']);
        $response = "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n\r\n$body";
    } else {
        // Run middleware
        $middleware->run(function() use ($conn, $path, &$response) {
            $response = "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\nX-Argos-Verdict: allow\r\nX-Argos-Reason: processed\r\n\r\n" . json_encode([
                'message' => 'PHP with Argos middleware',
                'path' => $path
            ]);
        });
        
        // If middleware didn't set response, use default
        if (!isset($response)) {
            $response = "HTTP/1.1 200 OK\r\nContent-Type: application/json\r\n\r\n{\"message\":\"ok\"}";
        }
    }
    
    fwrite($conn, $response);
    fclose($conn);
}

fclose($server);