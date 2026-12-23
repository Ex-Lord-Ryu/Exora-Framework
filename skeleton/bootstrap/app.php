<?php

declare(strict_types=1);

use App\Providers\AppServiceProvider;
use Exora\Core\Application;
use Exora\Core\DefaultProviders;

require __DIR__ . '/../vendor/autoload.php';

$app = new Application(dirname(__DIR__));
$app->registerProviders([...DefaultProviders::all(), AppServiceProvider::class]);
$app->bootstrap();

return $app;
