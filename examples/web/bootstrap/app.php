<?php

declare(strict_types=1);

use Exora\Auth\AuthServiceProvider;
use Exora\Core\Application;
use Exora\Database\DatabaseServiceProvider;
use Exora\Session\SessionServiceProvider;
use Exora\Validation\ValidationServiceProvider;
use Exora\View\ViewServiceProvider;

require __DIR__ . '/../../../vendor/autoload.php';

// Autoload the example app classes.
spl_autoload_register(static function (string $class): void {
    $prefix = 'App\\';

    if (!str_starts_with($class, $prefix)) {
        return;
    }

    $relative = str_replace('\\', '/', substr($class, strlen($prefix)));
    $file = __DIR__ . '/../app/' . $relative . '.php';

    if (is_file($file)) {
        require $file;
    }
});

$app = new Application(dirname(__DIR__));
$app->registerProviders([
    DatabaseServiceProvider::class,
    SessionServiceProvider::class,
    ValidationServiceProvider::class,
    ViewServiceProvider::class,
    AuthServiceProvider::class,
]);
$app->bootstrap();

return $app;
