<?php

namespace App\Support;

use Exora\Database\DB;

/**
 * Which Google or GitHub account belongs to which user.
 */
class SocialAccounts
{
    public static function userId(string $provider, string $providerId): int|string|null
    {
        $row = DB::table('social_accounts')->where('provider', '=', $provider)->where('provider_id', '=', $providerId)->first();

        return $row['user_id'] ?? null;
    }

    /**
     * One account of each service per user: a new one replaces the old.
     */
    public static function connect(int|string $userId, string $provider, string $providerId): void
    {
        self::disconnect($userId, $provider);
        DB::table('social_accounts')->where('provider', '=', $provider)->where('provider_id', '=', $providerId)->delete();
        DB::table('social_accounts')->insert([
            'user_id' => $userId,
            'provider' => $provider,
            'provider_id' => $providerId,
            'created_at' => date('Y-m-d H:i:s'),
        ]);
    }

    public static function disconnect(int|string $userId, string $provider): void
    {
        DB::table('social_accounts')->where('user_id', '=', $userId)->where('provider', '=', $provider)->delete();
    }

    public static function forget(int|string $userId): void
    {
        DB::table('social_accounts')->where('user_id', '=', $userId)->delete();
    }

    /**
     * @return list<string> the services connected to this user
     */
    public static function of(int|string $userId): array
    {
        $names = [];

        foreach (DB::table('social_accounts')->where('user_id', '=', $userId)->get() as $row) {
            $names[] = (string) $row['provider'];
        }

        return $names;
    }
}
