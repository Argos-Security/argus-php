<?php

namespace Argos\Middleware\WordPress;

class ArgosPlugin
{
    private static ?ArgosPlugin $instance = null;
    private ArgosMiddleware $middleware;

    public static function getInstance(): ArgosPlugin
    {
        if (self::$instance === null) {
            self::$instance = new self();
        }
        return self::$instance;
    }

    public function init(array $config = []): void
    {
        $this->middleware = new ArgosMiddleware($config);

        add_action('init', [$this, 'onInit'], 1);
        add_action('wp_loaded', [$this, 'onWpLoaded'], 1);
        add_action('shutdown', [$this, 'onShutdown']);

        add_filter('rest_pre_dispatch', [$this, 'onRestPreDispatch'], 10, 3);

        $this->initAdmin();
    }

    public function onInit(): void
    {
        $this->middleware->run();
    }

    public function onWpLoaded(): void
    {
        if (!did_action('init')) {
            $this->middleware->run();
        }
    }

    public function onShutdown(): void
    {
        $this->middleware->flushQueue();
    }

    public function onRestPreDispatch($result, \WP_REST_Server $server, \WP_REST_Request $request)
    {
        return $result;
    }

    private function initAdmin(): void
    {
        if (is_admin() || wp_doing_cron()) {
            return;
        }

        add_action('admin_menu', [$this, 'addAdminMenu']);
        add_action('admin_init', [$this, 'registerSettings']);

        add_action('wp_dashboard_setup', [$this, 'addDashboardWidget']);
    }

    public function addAdminMenu(): void
    {
        add_options_page(
            'Argos Security',
            'Argos Security',
            'manage_options',
            'argos-security',
            [$this, 'renderSettingsPage']
        );
    }

    public function registerSettings(): void
    {
        register_setting('argos_security', 'argos_api_key', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('argos_security', 'argos_environment_id', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('argos_security', 'argos_base_url', ['sanitize_callback' => 'esc_url_raw']);
        register_setting('argos_security', 'argos_mode', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('argos_security', 'argos_auto_block', ['sanitize_callback' => 'rest_sanitize_boolean']);
        register_setting('argos_security', 'argos_trusted_proxies', ['sanitize_callback' => 'sanitize_text_field']);
        register_setting('argos_security', 'argos_blocked_ips', ['sanitize_callback' => function($val) {
            return is_array($val) ? $val : [];
        }]);
    }

    public function renderSettingsPage(): void
    {
        if (!current_user_can('manage_options')) {
            return;
        }

        $blockedIPs = $this->middleware->getBlocklist();
        $stats = $this->getStats();

        ?>
        <div class="wrap">
            <h1>Argos Security Settings</h1>

            <form method="post" action="options.php">
                <?php settings_fields('argos_security'); ?>
                <?php do_settings_sections('argos_security'); ?>

                <table class="form-table">
                    <tr>
                        <th scope="row">API Key</th>
                        <td>
                            <input type="password" name="argos_api_key" value="<?php echo esc_attr(get_option('argos_api_key', '')); ?>" class="regular-text">
                            <p class="description">Your Argos API key. Can also be defined via <code>ARGOS_API_KEY</code> constant.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Environment ID</th>
                        <td>
                            <input type="text" name="argos_environment_id" value="<?php echo esc_attr(get_option('argos_environment_id', '')); ?>" class="regular-text">
                            <p class="description">Your Argos environment ID. Auto-detected if not provided. Can also be defined via <code>ARGOS_ENVIRONMENT_ID</code> constant.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Base URL</th>
                        <td>
                            <input type="url" name="argos_base_url" value="<?php echo esc_attr(get_option('argos_base_url', 'https://argos-api.tachynoix.net')); ?>" class="regular-text">
                            <p class="description">Argos API base URL. Can also be defined via <code>ARGOS_BASE_URL</code> constant.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Mode</th>
                        <td>
                            <select name="argos_mode">
                                <option value="sync" <?php selected(get_option('argos_mode', 'sync'), 'sync'); ?>>Sync (Block bad requests)</option>
                                <option value="async" <?php selected(get_option('argos_mode', 'sync'), 'async'); ?>>Async (Queue events)</option>
                            </select>
                            <p class="description">Sync mode blocks malicious requests immediately. Async mode queues events for batch processing.</p>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Auto-block IPs</th>
                        <td>
                            <label>
                                <input type="checkbox" name="argos_auto_block" value="1" <?php checked(get_option('argos_auto_block', true), true); ?>>
                                Automatically block IPs flagged by ML
                            </label>
                        </td>
                    </tr>
                    <tr>
                        <th scope="row">Trusted Proxies</th>
                        <td>
                            <input type="text" name="argos_trusted_proxies" value="<?php echo esc_attr(get_option('argos_trusted_proxies', '')); ?>" class="regular-text">
                            <p class="description">Comma-separated list of trusted proxy IPs/CIDRs. Can also be defined via <code>ARGOS_TRUSTED_PROXIES</code> constant.</p>
                        </td>
                    </tr>
                </table>

                <?php submit_button(); ?>
            </form>

            <hr>

            <h2>Statistics</h2>
            <table class="widefat">
                <thead>
                    <tr>
                        <th>Metric</th>
                        <th>Value</th>
                    </tr>
                </thead>
                <tbody>
                    <tr>
                        <td>Blocked IPs (local cache)</td>
                        <td><?php echo count($blockedIPs); ?></td>
                    </tr>
                    <tr>
                        <td>Events Processed (session)</td>
                        <td><?php echo isset($stats['events_processed']) ? $stats['events_processed'] : 0; ?></td>
                    </tr>
                    <tr>
                        <td>Threats Blocked (session)</td>
                        <td><?php echo isset($stats['threats_blocked']) ? $stats['threats_blocked'] : 0; ?></td>
                    </tr>
                </tbody>
            </table>

            <hr>

            <h2>Blocklist Management</h2>
            <?php if (!empty($blockedIPs)): ?>
            <table class="widefat">
                <thead>
                    <tr>
                        <th>IP Address</th>
                        <th>Reason</th>
                        <th>Blocked At</th>
                        <th>Actions</th>
                    </tr>
                </thead>
                <tbody>
                    <?php foreach ($blockedIPs as $ip => $data): ?>
                    <tr>
                        <td><code><?php echo esc_html($ip); ?></code></td>
                        <td><?php echo esc_html($data['reason'] ?? 'N/A'); ?></td>
                        <td><?php echo isset($data['blocked_at']) ? date('Y-m-d H:i:s', $data['blocked_at']) : 'N/A'; ?></td>
                        <td>
                            <button type="button" class="button button-small" onclick="argosUnblock('<?php echo esc_js($ip); ?>')">Unblock</button>
                        </td>
                    </tr>
                    <?php endforeach; ?>
                </tbody>
            </table>
            <?php else: ?>
            <p>No IPs currently blocked.</p>
            <?php endif; ?>
        </div>

        <script>
        function argosUnblock(ip) {
            if (!confirm('Unblock IP ' + ip + '?')) return;

            fetch(ajaxurl, {
                method: 'POST',
                headers: { 'Content-Type': 'application/x-www-form-urlencoded' },
                body: 'action=argos_unblock_ip&ip=' + encodeURIComponent(ip) + '&nonce=<?php echo wp_create_nonce('argos_unblock'); ?>'
            })
            .then(r => r.json())
            .then(data => {
                if (data.success) location.reload();
                else alert('Error: ' + data.data);
            });
        }
        </script>
        <?php
    }

    public function addDashboardWidget(): void
    {
        wp_add_dashboard_widget(
            'argos_security_dashboard',
            'Argos Security',
            [$this, 'renderDashboardWidget']
        );
    }

    public function renderDashboardWidget(): void
    {
        $stats = $this->getStats();
        $blockedIPs = $this->middleware->getBlocklist();

        $health = $this->checkHealth();

        ?>
        <div class="argos-dashboard-widget">
            <div class="argos-status <?php echo $health ? 'healthy' : 'error'; ?>">
                <span class="status-indicator"></span>
                <?php echo $health ? 'Connected' : 'Not Connected'; ?>
            </div>

            <div class="argos-stats">
                <div class="stat">
                    <span class="stat-value"><?php echo count($blockedIPs); ?></span>
                    <span class="stat-label">Blocked IPs</span>
                </div>
                <div class="stat">
                    <span class="stat-value"><?php echo isset($stats['threats_blocked']) ? $stats['threats_blocked'] : 0; ?></span>
                    <span class="stat-label">Threats Blocked</span>
                </div>
            </div>

            <p>
                <a href="<?php echo admin_url('options-general.php?page=argos-security'); ?>" class="button">Configure</a>
            </p>
        </div>

        <style>
        .argos-dashboard-widget { padding: 10px; }
        .argos-status { display: flex; align-items: center; gap: 8px; margin-bottom: 15px; }
        .status-indicator { width: 10px; height: 10px; border-radius: 50%; }
        .argos-status.healthy .status-indicator { background: #00a32a; }
        .argos-status.error .status-indicator { background: #dc3232; }
        .argos-stats { display: flex; gap: 20px; margin-bottom: 15px; }
        .stat { text-align: center; }
        .stat-value { display: block; font-size: 24px; font-weight: 600; }
        .stat-label { color: #666; font-size: 12px; }
        </style>
        <?php
    }

    private function getStats(): array
    {
        $stats = get_transient('argos_stats') ?: [
            'events_processed' => 0,
            'threats_blocked' => 0,
        ];
        return $stats;
    }

    private function checkHealth(): bool
    {
        if (!defined('ARGOS_API_KEY') && empty(get_option('argos_api_key', ''))) {
            return false;
        }

        $client = $this->getClient();
        if ($client) {
            return $client->healthCheck();
        }

        return false;
    }

    private function getClient(): ?\Argos\Client\ArgosClient
    {
        $apiKey = defined('ARGOS_API_KEY') ? ARGOS_API_KEY : get_option('argos_api_key', '');

        if (empty($apiKey)) {
            return null;
        }

        $config = new \Argos\Client\ArgosConfig(
            apiKey: $apiKey,
            environmentId: defined('ARGOS_ENVIRONMENT_ID') ? ARGOS_ENVIRONMENT_ID : (get_option('argos_environment_id') ?: null),
            baseUrl: defined('ARGOS_BASE_URL') ? ARGOS_BASE_URL : get_option('argos_base_url', 'https://argos-api.tachynoix.net')
        );

        return new \Argos\Client\ArgosClient($config);
    }
}