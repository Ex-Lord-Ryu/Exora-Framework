<?php

declare(strict_types=1);

namespace App\Http\Controllers\Auth;

use App\Support\ActivityLog;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\View\View;

class RegisterController extends AuthController
{
    public function show(): View
    {
        return view('auth.register');
    }

    public function store(Request $request): Response
    {
        $this->throttle('register|' . $request->ip(), 10, 60);

        $data = validate(
            [
                'name' => $request->input('name'),
                'email' => $this->inputEmail($request),
                'password' => $request->input('password'),
                'password_confirmation' => $request->input('password_confirmation'),
            ],
            [
                'name' => 'required|string|max:100',
                'email' => 'required|email|max:255|unique:users,email',
                'password' => 'required|string|min:8|max:200|confirmed',
            ],
            [],
            ['name' => __('nama')],
        );

        $user = $this->users()->create([
            'name' => $data['name'],
            'email' => $data['email'],
            'password' => $data['password'],
        ]);
        $this->guard()->login($user);
        ActivityLog::record($user->getAuthIdentifier(), 'registered', $request);

        return Response::redirect((string) config('auth.home', '/'));
    }
}
