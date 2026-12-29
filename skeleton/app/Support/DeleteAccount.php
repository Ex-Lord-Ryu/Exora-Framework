<?php

namespace App\Support;

use Exora\Auth\Authenticatable;
use Exora\Auth\TwoFactor;
use Exora\Database\DB;

/**
 * Everything an account leaves behind, removed in one place: used by the owner
 * on the security page and by an administrator.
 */
class DeleteAccount
{
    public static function delete(Authenticatable $user, TwoFactor $twoFactor): void
    {
        $id = $user->getAuthIdentifier();
        $email = $user->email;
        $avatar = $user->avatar;

        $twoFactor->disable($user);
        ActivityLog::forget($id);
        SocialAccounts::forget($id);
        app(\Exora\Auth\ApiTokens::class)->revokeAll($id);
        DB::table((string) config('auth.remember_table', 'remember_tokens'))->where('user_id', '=', $id)->delete();
        DB::table((string) config('auth.reset_table', 'password_reset_tokens'))->where('email', '=', $email)->delete();
        DB::table((string) config('auth.verification_table', 'email_verification_tokens'))->where('email', '=', $email)->delete();
        DB::table((string) config('auth.table', 'users'))->where('id', '=', $id)->delete();

        if (is_string($avatar) && $avatar !== '') {
            storage()->delete($avatar);
        }
    }
}
