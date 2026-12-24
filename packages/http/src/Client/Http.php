<?php

declare(strict_types=1);

namespace Exora\Http\Client;

/**
 * Call other services:
 *
 *   $rates = Http::get('https://api.example.com/rates', ['base' => 'IDR'])->throw()->json();
 *   Http::withToken($token)->post($url, ['total' => 150000]);
 *
 * Never build the address from what a visitor typed: the server would fetch
 * whatever they name, including addresses only it can reach.
 *
 * @method static Response get(string $url, array<string, mixed> $query = [])
 * @method static Response head(string $url, array<string, mixed> $query = [])
 * @method static Response post(string $url, array<mixed>|string $data = [])
 * @method static Response put(string $url, array<mixed>|string $data = [])
 * @method static Response patch(string $url, array<mixed>|string $data = [])
 * @method static Response delete(string $url, array<mixed>|string $data = [])
 * @method static PendingRequest withHeaders(array<string, string> $headers)
 * @method static PendingRequest withToken(string $token, string $type = 'Bearer')
 * @method static PendingRequest withBasicAuth(string $username, string $password)
 * @method static PendingRequest baseUrl(string $url)
 * @method static PendingRequest timeout(int $seconds)
 * @method static PendingRequest retry(int $times, int $waitMilliseconds = 200, bool $evenPost = false)
 * @method static PendingRequest asForm()
 * @method static PendingRequest followRedirects(int $times = 5)
 */
class Http
{
    private static ?Fake $fake = null;

    /**
     * @param array<mixed> $arguments
     */
    public static function __callStatic(string $method, array $arguments): mixed
    {
        return (new PendingRequest(self::$fake))->{$method}(...$arguments);
    }

    /**
     * In tests: nothing leaves the computer. Give answers by address, where "*"
     * matches anything; other addresses get an empty 200.
     *
     * @param array<string, Response|array<mixed>|string|int> $answers
     */
    public static function fake(array $answers = []): Fake
    {
        return self::$fake = new Fake($answers);
    }

    /**
     * Back to real requests.
     */
    public static function reset(): void
    {
        self::$fake = null;
    }
}
