<?php

declare(strict_types=1);

// Halaman akun. Dimuat dari routes/web.php, jadi memakai session dan CSRF.

use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\DashboardController;
use Exora\Http\Route;

Route::group(['middleware' => ['guest']], function (): void {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
    Route::get('/register', [RegisterController::class, 'show'])->name('register');
    Route::post('/register', [RegisterController::class, 'store']);
    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email']);
});

// Di luar "guest": tautan dari email harus bisa dibuka walau sedang masuk.
Route::get('/reset-password/{token}', [PasswordResetController::class, 'form'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'update']);

Route::group(['middleware' => ['auth']], function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile');
    Route::post('/profile', [ProfileController::class, 'update']);
    Route::get('/profile/photo', [ProfileController::class, 'photo'])->name('profile.photo');
    Route::get('/account/security', [SecurityController::class, 'show'])->name('security');
    Route::post('/account/password', [SecurityController::class, 'password']);
    Route::post('/account/logout-others', [SecurityController::class, 'logoutOthers']);
    Route::post('/account/delete', [SecurityController::class, 'destroy']);
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});
