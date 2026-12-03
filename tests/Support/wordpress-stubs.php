<?php
/**
 * Minimal WordPress function surface used by the plugin middleware. These
 * stubs let the middleware be unit-tested without a WordPress install.
 */

if (!defined('DAY_IN_SECONDS')) define('DAY_IN_SECONDS', 86400);
if (!defined('REST_REQUEST')) define('REST_REQUEST', false);

if (!function_exists('get_transient')) {
    function get_transient($key) { return $GLOBALS['wp_transients'][$key] ?? false; }
}
if (!function_exists('set_transient')) {
    function set_transient($key, $value, $expiration = 0) { $GLOBALS['wp_transients'][$key] = $value; return true; }
}
if (!function_exists('delete_transient')) {
    function delete_transient($key) { unset($GLOBALS['wp_transients'][$key]); return true; }
}
if (!function_exists('add_action')) {
    function add_action($hook, $callback, $priority = 10, $accepted = 1) { $GLOBALS['wp_actions'][$hook][] = $callback; return true; }
}
if (!function_exists('do_action')) {
    function do_action($hook, ...$args) { foreach ($GLOBALS['wp_actions'][$hook] ?? [] as $cb) { $cb(...$args); } }
}
if (!function_exists('is_admin')) { function is_admin() { return false; } }
if (!function_exists('wp_doing_ajax')) { function wp_doing_ajax() { return false; } }
if (!function_exists('wp_doing_cron')) { function wp_doing_cron() { return false; } }
if (!function_exists('home_url')) { function home_url($path = '') { return 'http://example.test' . $path; } }
if (!function_exists('add_query_arg')) {
    function add_query_arg($key, $value = null) { return 'http://example.test' . ($_SERVER['REQUEST_URI'] ?? '/'); }
}
if (!function_exists('status_header')) { function status_header($code) { $GLOBALS['wp_status'] = $code; } }
if (!function_exists('nocache_headers')) { function nocache_headers() {} }
if (!function_exists('is_feed')) { function is_feed() { return false; } }
if (!function_exists('wp_send_json_error')) {
    function wp_send_json_error($data = null, $status = null) {
        $GLOBALS['wp_status'] = $status;
        echo json_encode($data);
    }
}
if (!function_exists('esc_html')) { function esc_html($text) { return htmlspecialchars((string) $text, ENT_QUOTES); } }
if (!function_exists('esc_js')) { function esc_js($text) { return addslashes((string) $text); } }
if (!function_exists('get_option')) { function get_option($key, $default = false) { return $GLOBALS['wp_options'][$key] ?? $default; } }
if (!function_exists('is_user_logged_in')) { function is_user_logged_in() { return $GLOBALS['wp_logged_in'] ?? false; } }
if (!function_exists('wp_get_current_user')) {
    function wp_get_current_user() {
        $id = $GLOBALS['wp_user_id'] ?? 0;
        return $id ? (object) ['ID' => $id] : null;
    }
}
