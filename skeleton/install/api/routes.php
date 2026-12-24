<?php

use Exora\Http\Route;

Route::get('/', fn (): array => ['name' => config('app.name')])->name('home');
