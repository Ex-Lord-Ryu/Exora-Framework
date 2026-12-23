<?php

declare(strict_types=1);

namespace App\Http\Controllers;

use Exora\Auth\AuthManager;
use Exora\Auth\DatabaseUserProvider;
use Exora\Auth\RateLimiter;
use Exora\Http\Exception\ValidationException;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\View\View;

class AuthController
{
    public function showLogin(): View
    {
        return view('auth.login');
    }

    public function login(Request $request, AuthManager $auth, RateLimiter $limiter): Response
    {
        $data = $request->validate([
            'email' => 'required|email',
            'password' => 'required|string|min:6',
        ]);

        $key = 'login:' . $request->ip() . ':' . strtolower((string) $data['email']);

        // Count before checking the password so parallel requests cannot slip through.
        if ($limiter->hit($key, 60) > 5) {
            throw new ValidationException('Terlalu banyak percobaan login. Coba lagi nanti.', [
                'email' => ['Terlalu banyak percobaan. Coba lagi dalam ' . $limiter->availableIn($key) . ' detik.'],
            ]);
        }

        $guard = $auth->guard('session');

        if (!$guard->attempt(['email' => $data['email'], 'password' => $data['password']], (bool) $request->input('remember'))) {
            throw new ValidationException('Email atau password salah.', [
                'email' => ['Email atau password salah.'],
            ]);
        }

        $limiter->clear($key);

        return redirect('/products');
    }

    public function showRegister(): View
    {
        return view('auth.register');
    }

    public function register(Request $request, AuthManager $auth): Response
    {
        $data = $request->validate([
            'name' => 'required|string|min:2|max:100',
            'email' => 'required|email|unique:users,email',
            'password' => 'required|string|min:8|confirmed',
        ]);

        $provider = $auth->guard('session')->getProvider();

        if (!$provider instanceof DatabaseUserProvider) {
            throw new \RuntimeException('User provider is not supported for registration.');
        }

        $user = $provider->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);

        $auth->guard('session')->login($user);

        return redirect('/products');
    }

    public function logout(AuthManager $auth): Response
    {
        $auth->guard('session')->logout();

        return redirect('/login');
    }
}
