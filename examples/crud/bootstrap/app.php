<?php

declare(strict_types=1);

use Exora\Core\Application;
use Exora\Database\DatabaseServiceProvider;

require __DIR__ . '/../../../vendor/autoload.php';

$app = new Application(dirname(__DIR__));
$app->registerProviders(DatabaseServiceProvider::class);
$app->bootstrap();

return $app;
