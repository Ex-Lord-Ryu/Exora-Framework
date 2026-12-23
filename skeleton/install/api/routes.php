<?php

declare(strict_types=1);

use Exora\Http\Route;

Route::get('/', fn (): array => ['name' => config('app.name')])->name('home');
