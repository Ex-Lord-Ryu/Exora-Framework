<?php

declare(strict_types=1);

use App\Http\Controllers\HomeController;
use Exora\Http\Router\Router;

/** @var Router $router */

$router->get('/', [HomeController::class, 'index'])->name('home');
$router->get('/about', [HomeController::class, 'about'])->name('about');
