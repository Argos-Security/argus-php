# Laravel — wiring example

Laravel needs a full `laravel/laravel` skeleton (`artisan`, `app/`, `config/`,
`routes/`, etc.). The two files in this folder show exactly what you'd add
to an existing Laravel app:

## 1. `app/Http/Kernel.php`

```php
protected $middleware = [
    // Argos must run FIRST — before TrustHosts, etc.
    \Argos\Middleware\Laravel\ArgosMiddleware::class,
    \App\Http\Middleware\TrustHosts::class,
    // ... your other middleware
];
```

## 2. `config/services.php` (or `.env`)

```php
'argos' => [
    'api_key' => env('ARGOS_API_KEY'),
    'mode'    => 'sync',
],
```

## To verify against a real Laravel app

```bash
composer create-project laravel/laravel my-app
cd my-app
composer require argossecops/argos-sdk
# add the middleware to Kernel.php above
php artisan serve
```

The smoke routes (`GET /`, `GET /api/todos`, `POST /api/todos`) work the same
way as the other test apps once you wire two simple routes in `routes/web.php`.
