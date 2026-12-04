# Argos Security for WordPress

A WordPress plugin that integrates with the Argos Security SDK for real-time threat detection and fraud prevention.

## Requirements

- WordPress 5.0+
- PHP 8.0+
- Argos account with API key

## Installation

### Method 1: As Composer Dependency

If your WordPress project uses Composer:

```bash
composer require argossecops/argos-sdk
```

Then include the plugin file in your theme or mu-plugins:

```php
require_once WP_CONTENT_DIR . '/vendor/argossecops/argos-sdk/src/argos-wordpress/argos-security.php';
```

### Method 2: Standalone Plugin

1. Copy the `argos-wordpress` folder to your WordPress `wp-content/plugins/` directory
2. Activate the plugin through the WordPress admin
3. Configure your API key in Settings > Argos Security

## Configuration

### Option 1: WordPress Admin

Navigate to **Settings > Argos Security** and enter:
- API Key (required)
- Environment ID (optional, auto-detected)
- Base URL (defaults to Argos API)
- Mode: Sync (recommended) or Async
- Auto-block enabled IPs

### Option 2: wp-config.php Constants

```php
define('ARGOS_API_KEY', 'your-api-key');
define('ARGOS_ENVIRONMENT_ID', 'your-environment-id'); // Optional
define('ARGOS_BASE_URL', 'https://argos-api.tachynoix.net'); // Optional
define('ARGOS_TRUSTED_PROXIES', '192.168.1.0/24,10.0.0.0/8'); // Optional
```

Constants take precedence over admin settings.

## Usage

### Automatic Protection

Once configured, the plugin automatically:
- Checks incoming requests against the blocklist
- Analyzes requests using ML models
- Blocks malicious IPs automatically
- Displays friendly error page to blocked users

### PHP Helper Functions

```php
// Check if an IP is blocked
$status = argos_check_ip('192.168.1.1');
if ($status['blocked']) {
    // Handle blocked request
}

// Check if a user is blocked
$status = argos_check_user($userId);
if ($status['blocked']) {
    // Handle blocked user
}

// Log a custom event
$event = argos_log_event('purchase', [
    'user_id' => $userId,
    'order_id' => $orderId,
    'amount' => $total,
]);

if ($event && $event->signal === 'BLOCK') {
    // Handle suspicious activity
}

// Manually block an IP
argos_block_ip('192.168.1.1', 'Manual block for testing');

// Unblock an IP
argos_unblock_ip('192.168.1.1');
```

### Get Argos Client Directly

```php
$client = argos_client();

// All ArgosClient methods available
$event = $client->ingest([...]);
$blocked = $client->isBlocked('192.168.1.1');
$client->blockIP($ip, $envId, 'reason');
```

### Hooks & Filters

```php
// Fires when an IP is blocked
add_action('argos_ip_blocked', function($ip, $reason) {
    // Log to your analytics, send notifications, etc.
}, 10, 2);

// Fires when an IP is unblocked
add_action('argos_ip_unblocked', function($ip) {
    // Handle unblock event
}, 10, 1);

// Fires when an async event is processed
add_action('argos_event_processed', function($event) {
    // Handle processed event
}, 10, 1);
```

## Dashboard Widget

The plugin adds a dashboard widget showing:
- Connection status
- Number of blocked IPs
- Threats blocked this session

## Excluded Paths

The following paths are excluded by default:
- `/wp-admin/admin-ajax.php`
- `/favicon.ico`
- `/robots.txt`
- `/wp-json/*`

Additionally:
- WordPress admin pages (non-AJAX)
- REST API requests

## Security Notes

- Blocked IPs are stored in WordPress transients (cleared on updates)
- For production, consider using a persistent cache adapter
- API key is stored encrypted in WordPress options (ensure `AUTH_KEY` is set)

## License

MIT