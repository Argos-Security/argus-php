# WordPress — must-use plugin

WordPress integration goes in a **must-use plugin** so the middleware runs
on every request:

## `wp-content/mu-plugins/argos.php`

```php
<?php
/* Plugin Name: Argos Security */
require_once ABSPATH . 'vendor/autoload.php';

use Argos\Client\ArgosClient;
use Argos\Client\ArgosConfig;
use Argos\Middleware\WordPress\ArgosMiddleware;

$client = new ArgosClient(new ArgosConfig(getenv('ARGOS_API_KEY')));
(new ArgosMiddleware($client))->register();
```

The `register()` call hooks into `init` and `wp_loaded` so every WP request
is inspected. To verify against a real WordPress install:

```bash
docker run -d -p 18402:80 --name wp-argos wordpress
docker exec wp-argos bash -c "cd /var/www/html && composer require argossecops/argos-sdk"
docker exec wp-argos cp /path/to/this/argos.php /var/www/html/wp-content/mu-plugins/
```
