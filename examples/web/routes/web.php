<?php

declare(strict_types=1);

use App\Http\Controllers\AuthController;
use App\Http\Controllers\ProductController;
use Exora\Http\Router\Router;

/** @var Router $router */

$router->get('/', fn (): array => ['message' => 'Exora Web Example', 'login' => '/login']);

$router->group(['middleware' => ['guest']], function () use ($router): void {
    $router->get('/login', [AuthController::class, 'showLogin'])->name('login');
    $router->post('/login', [AuthController::class, 'login']);
    $router->get('/register', [AuthController::class, 'showRegister'])->name('register');
    $router->post('/register', [AuthController::class, 'register']);
});
$router->post('/logout', [AuthController::class, 'logout'])->name('logout');

$router->group(['middleware' => ['auth']], function () use ($router): void {
    $router->get('/products', [ProductController::class, 'index'])->name('products.index');
    $router->get('/products/create', [ProductController::class, 'create'])->name('products.create');
    $router->post('/products', [ProductController::class, 'store'])->name('products.store');
    $router->get('/products/{id}/edit', [ProductController::class, 'edit'])->name('products.edit');
    $router->put('/products/{id}', [ProductController::class, 'update'])->name('products.update');
    $router->delete('/products/{id}', [ProductController::class, 'destroy'])->name('products.destroy');
});
