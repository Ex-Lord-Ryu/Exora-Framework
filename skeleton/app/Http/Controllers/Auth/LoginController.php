<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Support\ActivityLog;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\View\View;

class LoginController extends AuthController
{
    public function show(): View
    {
        return view('auth.login');
    }

    public function store(Request $request): Response
    {
        $email = $this->inputEmail($request);
        $data = validate(
            ['email' => $email, 'password' => $request->input('password')],
            ['email' => 'required|email', 'password' => 'required|string|max:200'],
        );

        // Per account from one address, and per address across all accounts.
        $key = 'login|' . $email . '|' . $request->ip();
        $this->throttle($key, 5, 60);
        $this->throttle('login|' . $request->ip(), 30, 60);

        $credentials = ['email' => $email, 'password' => $data['password']];

        if (!$this->guard()->attempt($credentials, (bool) $request->input('remember'))) {
            $this->fail('email', __('Wrong email or password.'));
        }

        $this->limiter->clear($key);
        ActivityLog::record($this->guard()->id(), 'login', $request);

        return Response::redirect((string) config('auth.home', '/'));
    }

    public function destroy(): Response
    {
        $this->guard()->logout();

        return Response::redirect('/');
    }
}
