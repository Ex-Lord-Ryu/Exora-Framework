<?php

namespace App\Http\Controllers\Account;

use App\Support\ActivityLog;
use Exora\Http\Request;
use Exora\Http\Response;
use Exora\View\View;

class SecurityController extends AccountController
{
    public function show(): View
    {
        return view('account.security');
    }

    public function password(Request $request): Response
    {
        $this->confirmPassword($request, 'current_password');

        $data = validate(
            [
                'password' => $request->input('password'),
                'password_confirmation' => $request->input('password_confirmation'),
            ],
            ['password' => 'required|string|min:8|max:200|confirmed'],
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

    public function destroy(Request $request): Response
    {
        $this->confirmPassword($request, 'delete_password');

        $user = $this->user();
        $id = $user->getAuthIdentifier();
        $email = $user->email;
        $avatar = $user->avatar;

        $this->guard()->logout();
        ActivityLog::forget($id);
        $this->table((string) config('auth.remember_table', 'remember_tokens'))->where('user_id', '=', $id)->delete();
        $this->table((string) config('auth.reset_table', 'password_reset_tokens'))->where('email', '=', $email)->delete();
        $this->table((string) config('auth.verification_table', 'email_verification_tokens'))->where('email', '=', $email)->delete();
        $this->table((string) config('auth.table', 'users'))->where('id', '=', $id)->delete();

        if (is_string($avatar) && $avatar !== '') {
            storage('local')->delete($avatar);
        }

        return $this->back('/login', __('Your account has been deleted.'));
    }

    /**
     * Store the new hash and log in again, so this device stays signed in.
     */
    private function replaceHash(Request $request, string $password): void
    {
        $this->users()->updatePassword($this->user(), $password);
        $fresh = $this->users()->retrieveById($this->user()->getAuthIdentifier()) ?? $this->user();

        $this->guard()->login($fresh, isset($request->getCookieParams()['exora_remember']));
    }
}
