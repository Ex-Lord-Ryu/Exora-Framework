<?php

declare(strict_types=1);

namespace Exora\Core\Support;

use Exora\Core\Application;

/**
 * For the few texts the framework shows to people setting a project up:
 * Indonesian by default, English with APP_LOCALE=en.
 */
class Locale
{
    public static function choose(string $indonesian, string $english): string
    {
        $app = Application::getInstance();
        $locale = $app !== null && $app->has('config') ? $app->config('app.locale', 'id') : 'id';

        return $locale === 'en' ? $english : $indonesian;
    }
}
