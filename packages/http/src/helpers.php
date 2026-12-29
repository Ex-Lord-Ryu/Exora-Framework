<?php

declare(strict_types=1);

use Exora\Core\Application;
use Exora\Http\Redirector;
use Exora\Http\Response;
use Exora\Http\ResponseFactory;
use Exora\Http\Router\Router;

if (!function_exists('response')) {
    /**
     * Get the response factory or create a response.
     *
     * @param array<string, string|list<string>> $headers
     */
    function response(mixed $content = '', int $status = 200, array $headers = []): ResponseFactory|Response
    {
        $factory = new ResponseFactory();

        if (func_num_args() === 0) {
            return $factory;
        }

        if (is_array($content)) {
            return $factory->json($content, $status, $headers);
        }

        return $factory->make((string) $content, $status, $headers);
    }
}

if (!function_exists('redirect')) {
    /**
     * Get the redirector or create a redirect response.
     *
     * @param array<string, string|list<string>> $headers
     */
    function redirect(?string $to = null, int $status = 302, array $headers = []): Redirector|Response
    {
        $app = Application::getInstance();
        $router = null;

        if ($app !== null && $app->has(Router::class)) {
            $router = $app->make(Router::class);
        }

        $redirector = new Redirector($router instanceof Router ? $router : new Router());

        if ($to === null) {
            return $redirector;
        }

        return $redirector->to($to, $status, $headers);
    }
}

if (!function_exists('route')) {
    /**
     * Generate a URL for a named route.
     *
     * @param array<string, mixed> $parameters
     */
    function route(string $name, array $parameters = []): string
    {
        $app = Application::getInstance();

        if ($app === null || !$app->has(Router::class)) {
            throw new RuntimeException('Router is not available.');
        }

        $router = $app->make(Router::class);

        if (!$router instanceof Router) {
            throw new RuntimeException('Router is not available.');
        }

        return $router->url($name, $parameters);
    }
}

if (!function_exists('request')) {
    /**
     * Get the current request from the container.
     */
    function request(?string $key = null, mixed $default = null): mixed
    {
        $app = Application::getInstance();

        if ($app === null || !$app->has(\Psr\Http\Message\ServerRequestInterface::class)) {
            throw new RuntimeException('No current request is available.');
        }

        $request = $app->make(\Psr\Http\Message\ServerRequestInterface::class);

        if (!$request instanceof \Exora\Http\Request) {
            return $default;
        }

        if ($key === null) {
            return $request;
        }

        return $request->input($key, $default);
    }
}

if (!function_exists('abort')) {
    /**
     * Stop with an HTTP error: abort(403), abort(404, 'No such car').
     *
     * @param array<string, string|list<string>> $headers
     */
    function abort(int $status, string $message = '', array $headers = []): never
    {
        throw new Exora\Http\Exception\HttpException($status, $message, null, $headers);
    }
}

if (!function_exists('abort_if')) {
    function abort_if(mixed $condition, int $status, string $message = ''): void
    {
        if ($condition) {
            abort($status, $message);
        }
    }
}

if (!function_exists('abort_unless')) {
    function abort_unless(mixed $condition, int $status, string $message = ''): void
    {
        if (!$condition) {
            abort($status, $message);
        }
    }
}

if (!function_exists('url')) {
    /**
     * The full address of a path, from APP_URL.
     */
    function url(string $path = '/'): string
    {
        return rtrim((string) config('app.url', ''), '/') . '/' . ltrim($path, '/');
    }
}

if (!function_exists('asset')) {
    /**
     * The path of a file in public/, with a mark that changes when the file does.
     */
    function asset(string $path): string
    {
        $path = ltrim($path, '/');
        $app = Application::getInstance();
        $file = $app?->basePath('public/' . $path);

        return '/' . $path . ($file !== null && is_file($file) ? '?v=' . filemtime($file) : '');
    }
}

if (!function_exists('back')) {
    function back(string $fallback = '/', int $status = 302): Response
    {
        $redirector = redirect();
        assert($redirector instanceof Redirector);

        return $redirector->back($fallback, $status);
    }
}

if (!function_exists('signed_url')) {
    /**
     * A full link that stops working when altered, or after $minutes. The
     * route takes the "signed" middleware.
     *
     * @param array<string, scalar> $query
     */
    function signed_url(string $path, array $query = [], ?int $minutes = null): string
    {
        return url((new \Exora\Http\SignedUrl((string) config('app.key', '')))->make($path, $query, $minutes));
    }
}
