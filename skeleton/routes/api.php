<?php

declare(strict_types=1);

use Exora\Http\Router\Router;

/** @var Router $router */

$router->get('/api/health', fn (): array => ['status' => 'ok'])->name('api.health');
