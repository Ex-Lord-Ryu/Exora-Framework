<?php

declare(strict_types=1);

namespace Exora\Http;

use Exora\Http\Router\Router;

class Redirector
{
    public function __construct(protected Router $router)
    {
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    public function to(string $path, int $status = 302, array $headers = []): Response
    {
        return Response::redirect($path, $status, $headers);
    }

    /**
     * @param array<string, mixed> $parameters
     * @param array<string, string|list<string>> $headers
     */
    public function route(string $name, array $parameters = [], int $status = 302, array $headers = []): Response
    {
        return Response::redirect($this->router->url($name, $parameters), $status, $headers);
    }

    public function back(string $fallback = '/', int $status = 302): Response
    {
        $referer = $_SERVER['HTTP_REFERER'] ?? null;

        return Response::redirect(is_string($referer) && $referer !== '' ? $referer : $fallback, $status);
    }
}
