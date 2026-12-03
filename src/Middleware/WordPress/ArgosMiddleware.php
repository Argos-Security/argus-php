<?php

namespace Argos\Middleware\WordPress;

class ArgosMiddleware
{
    private array $config;
    private array $blockedIPs;
    private ?\Argos\Client\ArgosClient $injectedClient;

    public function __construct(array $config = [], ?\Argos\Client\ArgosClient $client = null)
    {
        $this->injectedClient = $client;
        $this->config = array_merge([
            'mode' => 'sync',
            'exclude_paths' => ['/wp-admin/admin-ajax.php', '/favicon.ico', '/robots.txt', '/wp-json/*'],
            'exclude_urls' => ['/health', '/api/health'],
            'include_headers' => true,
            'include_body' => true,
            'identity_header' => 'x-user-id',
            'blocklist_check' => true,
            'auto_block' => true,
            'log_threshold' => 0.5,
            'cache_ttl' => 300,
        ], $config);

        $this->blockedIPs = get_transient('argos_blocked_ips') ?: [];
        if (!is_array($this->blockedIPs)) {
            $this->blockedIPs = [];
        }
    }

    public function run(): void
    {
        $request = $this->getCurrentRequest();

        if ($this->shouldSkip($request)) {
            return;
        }

        $ip = $this->getClientIp();
        $userId = $this->getCurrentUserId();

        if ($this->isLocallyBlocked($ip)) {
            $this->blockedResponse($this->blockedIPs[$ip]['reason'] ?? 'blocked');
            return;
        }

        if ($this->config['blocklist_check'] && $client = $this->getArgosClient()) {
            $ipResult = $client->isBlocked($ip);
            if ($ipResult['blocked']) {
                $this->blockIP($ip, $ipResult['reason']);
                $this->blockedResponse($ipResult['reason']);
                return;
            }

            if ($userId !== null && $userId !== '') {
                $userResult = $client->isUserBlocked($userId);
                if ($userResult['blocked']) {
                    $this->blockIP($ip, $userResult['reason']);
                    $this->blockedResponse($userResult['reason']);
                    return;
                }
            }
        }

        if ($this->config['mode'] === 'async') {
            add_action('shutdown', function() use ($ip, $userId, $request) {
                $this->queueAsyncEvent($ip, $userId, $request);
            });
            return;
        }

        if ($this->getArgosClient()) {
            $client = $this->getArgosClient();
            $payload = $this->buildPayload($request);
            $metadata = $this->buildMetadata($request, $ip, $userId);

            try {
                $event = $client->ingest($payload, $metadata);

                $signal = $event->signal ?? 'ALLOW';
                $verdict = strtoupper($signal) === 'BLOCK' ? 'block' : 'allow';
                $reason = $event->anomalyScore !== null ? 'anomaly_score=' . $event->anomalyScore : 'ingest_response';

                set_transient('argos_last_verdict_' . md5($ip), [
                    'verdict' => $verdict,
                    'reason' => $reason,
                    'timestamp' => time(),
                ], $this->config['cache_ttl']);

                if ($verdict === 'block') {
                    if ($this->config['auto_block']) {
                        $this->blockIP($ip, $reason);
                    }
                    $this->blockedResponse($reason);
                    return;
                }
            } catch (\Exception $e) {
                if ($this->config['mode'] === 'sync') {
                    error_log('Argos Error: ' . $e->getMessage());
                }
            }
        }
    }

    private function queueAsyncEvent(string $ip, ?string $userId, array $request): void
    {
        if ($this->getArgosClient()) {
            $client = $this->getArgosClient();
            $payload = $this->buildPayload($request);
            $metadata = $this->buildMetadata($request, $ip, $userId);
            $client->queueEvent($payload, $metadata);
        }
    }

    private function getCurrentRequest(): array
    {
        return [
            'method' => isset($_SERVER['REQUEST_METHOD']) ? strtoupper($_SERVER['REQUEST_METHOD']) : 'GET',
            'path' => parse_url($_SERVER['REQUEST_URI'] ?? '/', PHP_URL_PATH),
            'url' => home_url(add_query_arg(null, null)),
            'ip' => $this->getClientIp(),
            'user_agent' => $_SERVER['HTTP_USER_AGENT'] ?? '',
            'body' => $_POST,
            'headers' => $this->getRequestHeaders(),
        ];
    }

    private function getRequestHeaders(): array
    {
        $headers = [];
        foreach ($_SERVER as $key => $value) {
            if (strpos($key, 'HTTP_') === 0) {
                $header = strtolower(str_replace('_', '-', substr($key, 5)));
                $headers[$header] = $value;
            }
        }
        return $headers;
    }

    private function getClientIp(): string
    {
        $directIp = $_SERVER['REMOTE_ADDR'] ?? 'unknown';
        $xForwardedFor = $_SERVER['HTTP_X_FORWARDED_FOR'] ?? null;
        $xRealIp = $_SERVER['HTTP_X_REAL_IP'] ?? null;

        return \Argos\Client\IpUtils::extractClientIp(
            $directIp,
            $xForwardedFor,
            $xRealIp,
            $this->getTrustedProxies()
        );
    }

    private function getCurrentUserId(): ?string
    {
        if (function_exists('is_user_logged_in') && is_user_logged_in()) {
            $user = wp_get_current_user();
            if ($user && $user->ID) {
                return (string) $user->ID;
            }
        }
        return null;
    }

    private function shouldSkip(array $request): bool
    {
        $path = $request['path'];
        $url = $request['url'];

        foreach ($this->config['exclude_paths'] as $excluded) {
            if (fnmatch($excluded, $path)) {
                return true;
            }
        }

        foreach ($this->config['exclude_urls'] as $excluded) {
            if (strpos($url, $excluded) !== false) {
                return true;
            }
        }

        if (is_admin() && !wp_doing_ajax()) {
            return true;
        }

        if (defined('REST_REQUEST') && REST_REQUEST) {
            return true;
        }

        return false;
    }

    private function buildPayload(array $request): array
    {
        $body = $request['body'] ?? [];
        unset($body['password'], $body['pwd'], $body['token'], $body['secret'], $body['woocommerce-login-nonce'], $body['_wpnonce']);

        $payload = [
            'event' => [
                'type' => 'http_request',
                'method' => $request['method'],
                'path' => $request['path'],
                'timestamp' => gmdate('Y-m-d\TH:i:s\Z'),
            ],
            'actor' => [
                'user_id' => $this->getCurrentUserId() ?: 'anonymous',
                'ip' => $request['ip'],
                'ua' => $request['user_agent'] ?: '',
            ],
            'data' => [
                'headers' => $this->config['include_headers'] ? ($request['headers'] ?? []) : [],
                'query' => $this->getQueryData(),
                'content_length' => (int) ($request['headers']['content-length'] ?? 0),
                'is_ajax' => (defined('DOING_AJAX') && DOING_AJAX) || str_contains($request['headers']['accept'] ?? '', 'application/json'),
            ],
        ];

        if ($this->config['include_body']) {
            $payload['data']['body'] = json_encode($body);
        }

        return $payload;
    }

    private function buildMetadata(array $request, string $ip, ?string $userId): array
    {
        $metadata = [
            'source' => 'middleware-wordpress-' . $this->config['mode'],
            'client_ip' => $ip,
            'schema_version' => '2',
        ];

        if ($userId) {
            $metadata['externalID'] = $userId;
        }

        return $metadata;
    }

    private function getQueryData(): array
    {
        $query = [];
        if (isset($_SERVER['QUERY_STRING'])) {
            parse_str($_SERVER['QUERY_STRING'], $query);
        }
        return $query;
    }

    private function blockIP(string $ip, string $reason): void
    {
        $this->blockedIPs[$ip] = [
            'reason' => $reason,
            'blocked_at' => time(),
        ];

        set_transient('argos_blocked_ips', $this->blockedIPs, DAY_IN_SECONDS);

        do_action('argos_ip_blocked', $ip, $reason);
    }

    private function isLocallyBlocked(string $ip): bool
    {
        return isset($this->blockedIPs[$ip]);
    }

    private function blockedResponse(?string $reason): void
    {
        status_header(403);
        nocache_headers();

        if (defined('REST_REQUEST') && REST_REQUEST) {
            wp_send_json_error([
                'code' => 'access_denied',
                'message' => 'Access denied',
                'data' => ['reason' => $reason],
            ], 403);
        }

        if (is_feed()) {
            status_header(403);
            echo 'Access denied';
            exit;
        }

?>
<!DOCTYPE html>
<html xmlns="http://www.w3.org/1999/xhtml" lang="en">
<head>
    <meta charset="UTF-8">
    <meta name="viewport" content="width=device-width, initial-scale=1.0">
    <title>Access Denied</title>
    <style>
        body { font-family: -apple-system, BlinkMacSystemFont, "Segoe UI", Roboto, sans-serif; background: #f7f7f7; margin: 0; padding: 40px 20px; }
        .container { max-width: 400px; margin: 0 auto; background: white; padding: 40px; border-radius: 8px; box-shadow: 0 2px 10px rgba(0,0,0,0.1); text-align: center; }
        h1 { color: #dc3545; margin: 0 0 20px; font-size: 24px; }
        p { color: #666; margin: 0 0 20px; line-height: 1.5; }
        .reason { background: #fff3cd; padding: 10px; border-radius: 4px; font-size: 14px; color: #856404; }
    </style>
</head>
<body>
    <div class="container">
        <h1>Access Denied</h1>
        <p>Your request has been blocked by our security system.</p>
        <?php if ($reason): ?>
        <div class="reason">Reason: <?php echo esc_html($reason); ?></div>
        <?php endif; ?>
    </div>
</body>
</html>
<?php
        exit;
    }

    private function getArgosClient(): ?\Argos\Client\ArgosClient
    {
        if ($this->injectedClient !== null) {
            return $this->injectedClient;
        }

        static $client = null;

        if ($client !== null) {
            return $client;
        }

        $apiKey = defined('ARGOS_API_KEY') ? ARGOS_API_KEY : get_option('argos_api_key', '');
        $environmentId = defined('ARGOS_ENVIRONMENT_ID') ? ARGOS_ENVIRONMENT_ID : get_option('argos_environment_id', '');
        $baseUrl = defined('ARGOS_BASE_URL') ? ARGOS_BASE_URL : get_option('argos_base_url', 'https://api.argossecops.com');

        if (empty($apiKey)) {
            return null;
        }

        $config = new \Argos\Client\ArgosConfig(
            apiKey: $apiKey,
            environmentId: $environmentId ?: null,
            baseUrl: $baseUrl,
            trustedProxies: $this->getTrustedProxies()
        );

        $client = new \Argos\Client\ArgosClient($config);
        return $client;
    }

    private function getTrustedProxies(): array
    {
        if (defined('ARGOS_TRUSTED_PROXIES')) {
            return array_map('trim', explode(',', ARGOS_TRUSTED_PROXIES));
        }

        $option = get_option('argos_trusted_proxies', '');
        if (empty($option)) {
            return [];
        }

        return array_map('trim', explode(',', $option));
    }

    public function flushQueue(): void
    {
        $client = $this->getArgosClient();
        if ($client) {
            $events = $client->flushQueue();
            foreach ($events as $event) {
                do_action('argos_event_processed', $event);
            }
        }
    }

    public function getBlocklist(): array
    {
        return $this->blockedIPs;
    }

    public function unblockIP(string $ip): void
    {
        unset($this->blockedIPs[$ip]);
        set_transient('argos_blocked_ips', $this->blockedIPs, DAY_IN_SECONDS);
        do_action('argos_ip_unblocked', $ip);
    }
}