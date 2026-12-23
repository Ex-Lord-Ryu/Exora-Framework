<?php

declare(strict_types=1);

use Exora\Core\Application;
use Exora\View\Htmlable;
use Exora\View\HtmlString;
use Exora\View\View;
use Exora\View\ViewFactory;

if (!function_exists('e')) {
    /**
     * Escape a value for safe HTML output. Htmlable values are returned as-is.
     */
    function e(mixed $value, bool $doubleEncode = true): string
    {
        if ($value instanceof Htmlable) {
            return $value->toHtml();
        }

        if ($value === null) {
            return '';
        }

        if (is_bool($value)) {
            return $value ? '1' : '';
        }

        if (is_array($value)) {
            return htmlspecialchars((string) json_encode($value), ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', $doubleEncode);
        }

        if (!is_scalar($value) && !$value instanceof Stringable) {
            return '';
        }

        return htmlspecialchars((string) $value, ENT_QUOTES | ENT_SUBSTITUTE, 'UTF-8', $doubleEncode);
    }
}

if (!function_exists('view')) {
    /**
     * Create a View instance.
     *
     * @param array<string, mixed> $data
     */
    function view(?string $name = null, array $data = []): ViewFactory|View
    {
        $app = Application::getInstance();

        if ($app === null || !$app->has(ViewFactory::class)) {
            throw new RuntimeException('View factory is not available. Register ViewServiceProvider.');
        }

        $factory = $app->make(ViewFactory::class);

        if (!$factory instanceof ViewFactory) {
            throw new RuntimeException('View factory is not available.');
        }

        if ($name === null) {
            return $factory;
        }

        return $factory->make($name, $data);
    }
}

if (!function_exists('html')) {
    /**
     * Mark a string as already-safe HTML.
     */
    function html(string $html): HtmlString
    {
        return new HtmlString($html);
    }
}
