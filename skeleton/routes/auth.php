<?php

// Account pages. Loaded from routes/web.php, so they get the session and CSRF.

use App\Http\Controllers\Account\ProfileController;
use App\Http\Controllers\Account\SecurityController;
use App\Http\Controllers\Account\TwoFactorController;
use App\Http\Controllers\Auth\ConfirmPasswordController;
use App\Http\Controllers\Auth\EmailVerificationController;
use App\Http\Controllers\Auth\LoginController;
use App\Http\Controllers\Auth\PasswordResetController;
use App\Http\Controllers\Auth\RegisterController;
use App\Http\Controllers\Auth\SocialController;
use App\Http\Controllers\Auth\TwoFactorChallengeController;
use App\Http\Controllers\DashboardController;
use Exora\Http\Route;

Route::group(['middleware' => ['guest']], function (): void {
    Route::get('/login', [LoginController::class, 'show'])->name('login');
    Route::post('/login', [LoginController::class, 'store']);
    Route::get('/two-factor', [TwoFactorChallengeController::class, 'show']);
    Route::post('/two-factor', [TwoFactorChallengeController::class, 'store']);

    if (config('auth.registration', true)) {
        Route::get('/register', [RegisterController::class, 'show'])->name('register');
        Route::post('/register', [RegisterController::class, 'store']);
    }

    Route::get('/forgot-password', [PasswordResetController::class, 'request'])->name('password.request');
    Route::post('/forgot-password', [PasswordResetController::class, 'email']);
});

// Sign in with Google or GitHub. Outside "guest": the same address also
// connects a service to the account that is signed in.
Route::get('/auth/{provider}', [SocialController::class, 'redirect']);
Route::get('/auth/{provider}/callback', [SocialController::class, 'callback']);

// Outside "guest": an emailed link must open even while signed in.
Route::get('/reset-password/{token}', [PasswordResetController::class, 'form'])->name('password.reset');
Route::post('/reset-password', [PasswordResetController::class, 'update']);

// Signed out, this asks to log in first instead of losing the link.
Route::get('/email/verify/{token}', [EmailVerificationController::class, 'confirm'])->name('verification.confirm');

// Add 'verified' next to 'auth' for pages that need a confirmed address.
Route::group(['middleware' => ['auth', 'verified']], function (): void {
    Route::get('/dashboard', [DashboardController::class, 'index'])->name('dashboard');
});

// Open to unverified accounts too, so a mistyped address can be corrected.
Route::group(['middleware' => ['auth']], function (): void {
    Route::get('/email/verify', [EmailVerificationController::class, 'notice'])->name('verification.notice');
    Route::post('/email/verify', [EmailVerificationController::class, 'resend']);
    Route::get('/confirm-password', [ConfirmPasswordController::class, 'show']);
    Route::post('/confirm-password', [ConfirmPasswordController::class, 'store']);
    Route::get('/profile', [ProfileController::class, 'edit'])->name('profile');
    Route::post('/profile', [ProfileController::class, 'update']);
    Route::get('/profile/photo', [ProfileController::class, 'photo'])->name('profile.photo');
    Route::get('/account/security', [SecurityController::class, 'show'])->name('security');
    Route::post('/account/password', [SecurityController::class, 'password']);
    Route::post('/account/logout-others', [SecurityController::class, 'logoutOthers']);
    Route::post('/account/delete', [SecurityController::class, 'destroy']);
    Route::get('/account/two-factor', [TwoFactorController::class, 'show']);
    Route::post('/account/two-factor', [TwoFactorController::class, 'start']);
    Route::post('/account/two-factor/confirm', [TwoFactorController::class, 'confirm']);
    Route::post('/account/two-factor/codes', [TwoFactorController::class, 'codes']);
    Route::post('/account/two-factor/disable', [TwoFactorController::class, 'destroy']);
    Route::post('/account/social/{provider}', [SocialController::class, 'connect']);
    Route::post('/account/social/{provider}/disconnect', [SocialController::class, 'disconnect']);
    Route::post('/logout', [LoginController::class, 'destroy'])->name('logout');
});

require __DIR__ . '/admin.php';
