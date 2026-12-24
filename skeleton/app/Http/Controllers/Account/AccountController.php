<?php

namespace App\Http\Controllers\Account;

use App\Http\Controllers\Auth\AuthController;
use Exora\Auth\Authenticatable;
use Exora\Database\DB;
use Exora\Database\Query\Builder;
use Exora\Http\Request;
use Exora\Http\Response;

/**
 * Base of the account settings pages. Their routes use the "auth" middleware.
 */
abstract class AccountController extends AuthController
{
    protected function user(): Authenticatable
    {
        return $this->guard()->user() ?? throw new \RuntimeException('Route akun harus memakai middleware "auth".');
    }

    protected function table(string $name): Builder
    {
        return DB::table($name);
    }

    protected function userRow(): Builder
    {
        return $this->table((string) config('auth.table', 'users'))->where('id', '=', $this->user()->getAuthIdentifier());
    }

    /**
     * Make sure the requester knows the password, with a limit on attempts.
     */
    protected function confirmPassword(Request $request, string $field): void
    {
        $key = 'confirm|' . $this->user()->getAuthIdentifier();
        $this->throttle($key, 5, 60, $field);

        validate([$field => $request->input($field)], [$field => 'required|string|current_password'], [], [$field => 'password']);

        $this->limiter->clear($key);
    }

    protected function back(string $to, string $status): Response
    {
        session()->flash('status', $status);

        return Response::redirect($to);
    }

    /**
     * Store the new hash and log in again, so this device stays signed in.
     */
    protected function replaceHash(Request $request, string $password): void
    {
        $this->users()->updatePassword($this->user(), $password);
        $fresh = $this->users()->retrieveById($this->user()->getAuthIdentifier()) ?? $this->user();

        $this->guard()->login($fresh, isset($request->getCookieParams()['exora_remember']));
    }
}
