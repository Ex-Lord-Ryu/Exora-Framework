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

if (!function_exists('inertia')) {
    /**
     * Build a page response for the SPA adapter: returns an HtmlString shell
     * for normal requests, or a JSON payload when the client sent X-Exora-Page.
     *
     * @param array<string, mixed> $props
     * @param array<string, mixed> $options
     */
    function inertia(string $component, array $props = [], array $options = []): mixed
    {
        $app = Application::getInstance();

        if ($app === null || !$app->has(\Exora\View\ViewFactory::class)) {
            throw new RuntimeException('View factory is not available. Register ViewServiceProvider.');
        }

        $views = $app->make(\Exora\View\ViewFactory::class);

        if (!$views instanceof \Exora\View\ViewFactory) {
            throw new RuntimeException('View factory is not available.');
        }

        $page = new \Exora\View\Inertia\Page($views);
        $header = '';
        $url = (string) ($_SERVER['REQUEST_URI'] ?? '/');

        if ($app->has(\Psr\Http\Message\ServerRequestInterface::class)) {
            $current = $app->make(\Psr\Http\Message\ServerRequestInterface::class);

            if ($current instanceof \Psr\Http\Message\ServerRequestInterface) {
                $header = $current->getHeaderLine(\Exora\View\Inertia\Page::HEADER);
                $url = (string) $current->getUri();
            }
        } else {
            $header = is_string($_SERVER['HTTP_X_EXORA_PAGE'] ?? null) ? $_SERVER['HTTP_X_EXORA_PAGE'] : '';
        }

        if (strtolower(trim($header)) === 'true') {
            return $page->navigationPayload($header, $component, $props, $url, (string) ($options['version'] ?? ''));
        }

        return $page->render($component, $props, $options);
    }
}

if (!function_exists('method_field')) {
    function method_field(string $method): Exora\View\HtmlString
    {
        return new Exora\View\HtmlString('<input type="hidden" name="_method" value="' . e(strtoupper($method)) . '">');
    }
}
