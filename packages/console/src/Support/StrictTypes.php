<?php

declare(strict_types=1);

namespace Exora\Console\Support;

use Exora\Core\Application;

/**
 * Whether a project writes declare(strict_types=1) in its own PHP files:
 * config "app.strict". Projects made before the setting have it in their
 * files, so without the setting the answer is yes.
 */
class StrictTypes
{
    public static function enabled(): bool
    {
        $app = Application::getInstance();

        return $app === null || !$app->has('config') || (bool) $app->config('app.strict', true);
    }

    /**
     * A generated PHP file, following the project's choice.
     */
    public static function apply(string $code): string
    {
        return self::enabled() ? $code : (string) preg_replace('/\R\Rdeclare\(strict_types=1\);/', '', $code, 1);
    }

    /**
     * The same code with the line added after "<?php".
     */
    public static function add(string $code): string
    {
        if (str_contains($code, 'declare(strict_types=1)')) {
            return $code;
        }

        $newline = str_contains($code, "\r\n") ? "\r\n" : "\n";

        return (string) preg_replace('/<\?php(?=\R)/', "<?php{$newline}{$newline}declare(strict_types=1);", $code, 1);
    }
}
