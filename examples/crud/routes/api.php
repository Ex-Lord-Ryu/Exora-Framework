<?php

declare(strict_types=1);

use App\Http\Controllers\ProductController;
use Exora\Http\Router\Router;

/** @var Router $router */

$router->apiResource('products', ProductController::class);
