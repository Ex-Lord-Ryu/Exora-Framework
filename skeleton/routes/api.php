<?php

use Exora\Http\Route;

Route::get('/api/health', fn (): array => ['status' => 'ok'])->name('api.health');
