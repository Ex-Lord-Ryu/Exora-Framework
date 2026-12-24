<?php

use App\Http\Controllers\StatusController;
use Exora\Http\Route;

Route::get('/', [StatusController::class, 'index'])->name('home');
