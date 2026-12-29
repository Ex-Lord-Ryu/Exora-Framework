<?php

namespace App\Http\Controllers\Auth;

use App\Support\ActivityLog;
use Exora\Auth\TwoFactor;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\View\View;

class LoginController extends AuthController
{
    public function show(): View
    {
        return view('auth.login');
    }

    public function store(Request $request, TwoFactor $twoFactor): Response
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

        // One account, guessed from many addresses. A password reset lifts it.
        $account = 'login-account|' . $email;
        $allowed = (int) config('auth.account_attempts', 20);

        if ($allowed > 0) {
            $this->throttle($account, $allowed, 900);
        }

        $credentials = ['email' => $email, 'password' => $data['password']];

        $user = $this->guard()->validate($credentials);

        if ($user === null) {
            $this->fail('email', __('Wrong email or password.'));
        }

        $this->limiter->clear($key);
        $this->limiter->clear($account);
        $remember = (bool) $request->input('remember');

        // Not logged in yet: only remembered until the code is given.
        if ($twoFactor->enabled($user)) {
            session()->regenerate();
            TwoFactorChallengeController::begin($user, $remember);

            return Response::redirect('/two-factor');
        }

        $this->guard()->login($user, $remember);
        ActivityLog::record($this->guard()->id(), 'login', $request);

        return Response::redirect((string) config('auth.home', '/'));
    }

    public function destroy(): Response
    {
        $this->guard()->logout();

        return Response::redirect('/');
    }
}
