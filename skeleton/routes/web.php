<?php

declare(strict_types=1);

use App\Http\Controllers\HomeController;
use Exora\Http\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/about', [HomeController::class, 'about'])->name('about');

require __DIR__ . '/auth.php';
