<?php

// Administrator pages. "php exora make:admin" adds its routes below.

use App\Http\Controllers\Admin\UserController;
use Exora\Http\Route;

Route::group(['middleware' => ['auth', 'verified', 'admin']], function (): void {
    Route::get('/admin/users', [UserController::class, 'index'])->name('admin.users');
    Route::post('/admin/users/{id}/role', [UserController::class, 'role']);
    Route::post('/admin/users/{id}/delete', [UserController::class, 'destroy']);
});
