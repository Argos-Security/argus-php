<?php
/**
 * Plugin Name: Argos Security
 * Plugin URI: https://argos.io
 * Description: Real-time threat detection and fraud prevention for WordPress
 * Version: 1.0.0
 * Author: Argos
 * Author URI: https://argos.io
 * License: MIT
 * Text Domain: argos-security
 * Requires at least: 5.0
 * Requires PHP: 8.0
 */

if (!defined('ABSPATH')) {
    exit;
}

require_once __DIR__ . '/../vendor/autoload.php';

use Argos\Middleware\WordPress\ArgosPlugin;

define('ARGOS_PLUGIN_VERSION', '1.0.0');

add_action('plugins_loaded', function() {
    $plugin = ArgosPlugin::getInstance();

    $config = [
        'mode' => get_option('argos_mode', 'sync') ?: 'sync',
        'auto_block' => (bool) get_option('argos_auto_block', true),
    ];

    $plugin->init($config);
});

add_action('admin_post_argos_unblock_ip', function() {
    if (!current_user_can('manage_options')) {
        wp_die('Unauthorized');
    }

    check_admin_referer('argos_unblock');

    $ip = isset($_POST['ip']) ? sanitize_text_field($_POST['ip']) : '';

    if (empty($ip)) {
        wp_redirect(add_query_arg('error', 'invalid_ip', wp_get_referer()));
        exit;
    }

    $plugin = ArgosPlugin::getInstance();
    $plugin->unblockIP($ip);

    wp_redirect(add_query_arg('message', 'unblocked', wp_get_referer()));
    exit;
});

add_action('wp_ajax_argos_unblock_ip', function() {
    if (!current_user_can('manage_options')) {
        wp_send_json_error('Unauthorized');
    }

    check_ajax_referer('argos_unblock');

    $ip = isset($_POST['ip']) ? sanitize_text_field($_POST['ip']) : '';

    if (empty($ip)) {
        wp_send_json_error('Invalid IP');
    }

    $plugin = ArgosPlugin::getInstance();
    $plugin->unblockIP($ip);

    wp_send_json_success();
});

add_filter('plugin_action_links_' . plugin_basename(__FILE__), function($links) {
    $settings_link = '<a href="' . admin_url('options-general.php?page=argos-security') . '">Settings</a>';
    array_unshift($links, $settings_link);
    return $links;
});

function argos_client(): \Argos\Client\ArgosClient
{
    static $client = null;

    if ($client === null) {
        $apiKey = defined('ARGOS_API_KEY') ? ARGOS_API_KEY : get_option('argos_api_key', '');

        if (empty($apiKey)) {
            throw new \Exception('Argos API key not configured');
        }

        $config = new \Argos\Client\ArgosConfig(
            apiKey: $apiKey,
            environmentId: defined('ARGOS_ENVIRONMENT_ID') ? ARGOS_ENVIRONMENT_ID : (get_option('argos_environment_id') ?: null),
            baseUrl: defined('ARGOS_BASE_URL') ? ARGOS_BASE_URL : get_option('argos_base_url', 'https://argos-api.tachynoix.net')
        );

        $client = new \Argos\Client\ArgosClient($config);
    }

    return $client;
}

function argos_check_user(int $userId): array
{
    try {
        $client = argos_client();
        $ip = $_SERVER['REMOTE_ADDR'] ?? '';
        return $client->checkAccess($ip, (string) $userId);
    } catch (\Exception $e) {
        return ['blocked' => false, 'block_reason' => ''];
    }
}

function argos_check_ip(string $ip = ''): array
{
    try {
        $client = argos_client();
        $ip = $ip ?: ($_SERVER['REMOTE_ADDR'] ?? '');
        return $client->isBlocked($ip);
    } catch (\Exception $e) {
        return ['blocked' => false, 'ip' => $ip, 'reason' => ''];
    }
}

function argos_log_event(string $eventType, array $payload = []): ?\Argos\Models\Event
{
    try {
        $client = argos_client();
        return $client->ingest(array_merge([
            'event_type' => $eventType,
            'ip' => $_SERVER['REMOTE_ADDR'] ?? '',
        ], $payload));
    } catch (\Exception $e) {
        error_log('Argos Error: ' . $e->getMessage());
        return null;
    }
}

function argos_block_ip(string $ip, string $reason = ''): array
{
    try {
        $client = argos_client();
        $envId = defined('ARGOS_ENVIRONMENT_ID') ? ARGOS_ENVIRONMENT_ID : get_option('argos_environment_id', '');
        return $client->blockIP($ip, $envId, $reason);
    } catch (\Exception $e) {
        return ['error' => $e->getMessage()];
    }
}

function argos_unblock_ip(string $ip): void
{
    try {
        $client = argos_client();
        $client->unblock($ip);
    } catch (\Exception $e) {
        error_log('Argos Error: ' . $e->getMessage());
    }
}