<?php

namespace App\Support;

use Exora\Database\DB;
use Exora\Http\Request;

/**
 * Important events on an account, shown on its owner's dashboard.
 */
class ActivityLog
{
    /** Entries kept per account. */
    private const KEEP = 50;

    /**
     * Pass no request when someone else did it: their device and address are
     * not for the owner of the account to see.
     */
    public static function record(int|string $userId, string $action, ?Request $request): void
    {
        DB::table('activities')->insert([
            'user_id' => $userId,
            'action' => $action,
            'device' => $request === null ? '-' : self::device($request->userAgent()),
            'ip' => $request === null ? '' : $request->ip(),
            'created_at' => date('Y-m-d H:i:s'),
        ]);

        $oldest = DB::table('activities')->where('user_id', '=', $userId)->orderBy('id', 'desc')->offset(self::KEEP)->limit(1)->first();

        if ($oldest !== null) {
            DB::table('activities')->where('user_id', '=', $userId)->where('id', '<=', $oldest['id'])->delete();
        }
    }

    /**
     * @return list<list<string>> event, device, time
     */
    public static function latest(int|string $userId, int $limit = 5): array
    {
        $rows = [];

        foreach (DB::table('activities')->where('user_id', '=', $userId)->orderBy('id', 'desc')->limit($limit)->get() as $row) {
            $time = strtotime((string) $row['created_at']);
            $rows[] = [
                self::label((string) $row['action']),
                (string) $row['ip'] === '' ? (string) $row['device'] : $row['device'] . ' (' . $row['ip'] . ')',
                $time === false ? '' : date('d/m/Y H:i', $time),
            ];
        }

        return $rows;
    }

    public static function forget(int|string $userId): void
    {
        DB::table('activities')->where('user_id', '=', $userId)->delete();
    }

    private static function label(string $action): string
    {
        return match ($action) {
            'registered' => __('Account created'),
            'login' => __('Log in'),
            'profile' => __('Profile changed'),
            'email' => __('Email changed'),
            'password' => __('Password changed'),
            'password_reset' => __('Password reset'),
            'email_verified' => __('Email verified'),
            'two_factor_on' => __('Two-factor authentication turned on'),
            'two_factor_off' => __('Two-factor authentication turned off'),
            'logout_others' => __('Other devices signed out'),
            'social_on' => __('Sign-in service connected'),
            'social_off' => __('Sign-in service disconnected'),
            'role' => __('Role changed by an administrator'),
            'admin_data' => __('Data changed as administrator'),
            default => $action,
        };
    }

    /**
     * A summary such as "Chrome, Windows", not the whole user agent.
     */
    private static function device(string $agent): string
    {
        $first = static function (array $names) use ($agent): ?string {
            foreach ($names as $part => $name) {
                if (str_contains($agent, $part)) {
                    return $name;
                }
            }

            return null;
        };

        $browser = $first(['Edg' => 'Edge', 'OPR' => 'Opera', 'Firefox' => 'Firefox', 'Chrome' => 'Chrome', 'Safari' => 'Safari']);
        $system = $first(['Android' => 'Android', 'iPhone' => 'iPhone', 'iPad' => 'iPad', 'Windows' => 'Windows', 'Mac OS' => 'macOS', 'Linux' => 'Linux']);

        return implode(', ', array_filter([$browser, $system])) ?: '-';
    }
}
