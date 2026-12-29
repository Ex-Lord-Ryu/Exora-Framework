<?php

namespace App\Http\Controllers\Account;

use App\Support\ActivityLog;
use App\Support\DeleteAccount;
use App\Support\SocialAccounts;
use Exora\Auth\OAuth\SocialLogin;
use Exora\Auth\TwoFactor;
use Exora\Database\DB;
use Exora\Http\Exception\ValidationException;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\View\View;

class SecurityController extends AccountController
{
    public function show(TwoFactor $twoFactor, SocialLogin $social): View
    {
        $enabled = $twoFactor->enabled($this->user());

        return view('account.security', [
            'twoFactor' => $enabled,
            'showTwoFactor' => $enabled || $twoFactor->available(),
            'backupCodes' => (array) session('backup_codes', []),
            'services' => $social->enabled(),
            'connected' => $social->enabled() === [] ? [] : SocialAccounts::of($this->user()->getAuthIdentifier()),
        ]);
    }

    public function password(Request $request): Response
    {
        $this->confirmPassword($request, 'current_password');

        $data = validate(
            [
                'password' => $request->input('password'),
                'password_confirmation' => $request->input('password_confirmation'),
            ],
            ['password' => 'required|string|min:8|max:200|confirmed|uncommon_password'],
        );

        $this->replaceHash($request, (string) $data['password']);
        ActivityLog::record($this->user()->getAuthIdentifier(), 'password', $request);

        return $this->back('/account/security', __('Password changed. Other devices are signed out.'));
    }

    public function logoutOthers(Request $request): Response
    {
        $this->confirmPassword($request, 'logout_password');

        // A new hash of the same password: older sessions and "remember me"
        // logins are tied to the old hash, so all of them end.
        $this->replaceHash($request, (string) $request->input('logout_password'));
        ActivityLog::record($this->user()->getAuthIdentifier(), 'logout_others', $request);

        return $this->back('/account/security', __('Other devices are signed out.'));
    }

    public function destroy(Request $request, TwoFactor $twoFactor): Response
    {
        $this->confirmPassword($request, 'delete_password');

        $user = $this->user();
        $table = (string) config('auth.table', 'users');

        // Without an administrator nobody can manage the accounts anymore.
        if ($user->role === 'admin' && DB::table($table)->where('role', '=', 'admin')->count() === 1
            && DB::table($table)->count() > 1) {
            $message = __('You are the only administrator. Make someone else an administrator first.');

            throw new ValidationException($message, ['delete_password' => [$message]]);
        }

        $this->guard()->logout();
        DeleteAccount::delete($user, $twoFactor);

        return $this->back('/login', __('Your account has been deleted.'));
    }
}
