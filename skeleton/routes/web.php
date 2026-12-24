<?php

declare(strict_types=1);

use App\Http\Controllers\HomeController;
use App\Http\Controllers\LocaleController;
use Exora\Http\Route;

Route::get('/', [HomeController::class, 'index'])->name('home');
Route::get('/about', [HomeController::class, 'about'])->name('about');
Route::get('/locale/{locale}', [LocaleController::class, 'update'])->name('locale');

require __DIR__ . '/auth.php';
