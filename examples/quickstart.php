<?php
/**
 * Quick start used in README.md. Requires the mock gateway:
 *
 *   php -S 127.0.0.1:19000 scripts/mock_gateway.php &
 *   php examples/quickstart.php
 */

require __DIR__ . '/../vendor/autoload.php';

use Argos\Client\ArgosClient;
use Argos\Client\ArgosConfig;

$client = new ArgosClient(new ArgosConfig(
    apiKey: getenv('ARGOS_API_KEY') ?: 'argos_env_local_quickstart',
    baseUrl: getenv('ARGOS_BASE_URL') ?: 'http://127.0.0.1:19000',
    autoBlockOnBlock: true,
));

$client->initialize();
echo 'environmentId: ' . $client->getConfig()->environmentId . PHP_EOL;

$allowed = $client->ingest(
    ['event_type' => 'login', 'user_id' => 'user_123', 'status' => 'success'],
    ['client_ip' => '203.0.113.10']
);
echo 'benign verdict: ' . $allowed->signal . ' anomaly: ' . $allowed->anomalyScore . PHP_EOL;

$blocked = $client->ingest(
    ['event_type' => 'search', 'user_id' => 'user_123', 'query' => '<script>alert(1)</script>'],
    ['client_ip' => '198.51.100.77']
);
echo 'malicious verdict: ' . $blocked->signal . ' anomaly: ' . $blocked->anomalyScore . PHP_EOL;

// autoBlockOnBlock wrote the IP into the local TTL cache.
$access = $client->isBlocked('198.51.100.77');
echo 'isBlocked(198.51.100.77): ' . ($access['blocked'] ? 'true' : 'false') . ' ' . $access['reason'] . PHP_EOL;

echo 'health: ' . ($client->healthCheck() ? 'ok' : 'unreachable') . PHP_EOL;
