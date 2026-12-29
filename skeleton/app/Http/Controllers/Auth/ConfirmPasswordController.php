<?php

namespace App\Http\Controllers\Auth;

use Exora\Auth\Middleware\ConfirmPassword;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\View\View;

/**
 * The page the "confirm" middleware sends people to.
 */
class ConfirmPasswordController extends AuthController
{
    public function show(): View
    {
        return view('auth.confirm');
    }

    public function store(Request $request): Response
    {
        $id = $this->guard()->id();
        $key = 'confirm|' . $id;
        $this->throttle($key, 5, 60, 'password');

        validate(['password' => $request->input('password')], ['password' => 'required|string|max:200|current_password']);

        $this->limiter->clear($key);
        session()->put(ConfirmPassword::KEY, ['user' => (string) $id, 'at' => time()]);
        $intended = (string) session()->get('auth.intended', (string) config('auth.home', '/'));
        session()->forget('auth.intended');

        return Response::redirect($intended);
    }
}
