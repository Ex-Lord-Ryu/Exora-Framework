<?php

use App\Http\Controllers\StatusController;
use Exora\Http\Route;

Route::get('/api/health', [StatusController::class, 'health'])->name('api.health');
