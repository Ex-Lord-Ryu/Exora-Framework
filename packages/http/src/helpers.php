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
