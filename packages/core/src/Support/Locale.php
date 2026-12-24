<?php

declare(strict_types=1);

namespace Exora\Core\Support;

use Exora\Core\Application;

class Locale
{
    /** Cookie holding the language a visitor picked. */
    public const COOKIE = 'exora_locale';

    public static function current(): string
    {
        $app = Application::getInstance();

        return $app !== null && $app->has('config') ? (string) $app->config('app.locale', 'id') : 'id';
    }

    /**
     * The languages a visitor may pick: config "app.locales". Empty when the
     * application offers no choice.
     *
     * @return list<string>
     */
    public static function available(): array
    {
        $app = Application::getInstance();
        $locales = $app !== null && $app->has('config') ? (array) $app->config('app.locales', []) : [];

        return array_values(array_filter(
            array_map(static fn (mixed $code): string => trim((string) $code), $locales),
            self::isValid(...),
        ));
    }

    public static function isValid(string $code): bool
    {
        return preg_match('/^[A-Za-z]{2,3}([_-][A-Za-z]+)?$/', $code) === 1;
    }

    /**
     * For the few texts the framework shows to people setting a project up:
     * Indonesian for any "id" locale, English otherwise.
     */
    public static function choose(string $indonesian, string $english): string
    {
        return preg_match('/^id([_-]|$)/i', self::current()) === 1 ? $indonesian : $english;
    }
}
