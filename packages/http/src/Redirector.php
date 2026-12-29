<?php

declare(strict_types=1);

namespace Exora\Http;

use Exora\Core\Application;
use Exora\Http\Router\Router;
use Psr\Http\Message\ServerRequestInterface;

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

    /**
     * To the page the visitor came from, when it is one of this site's. The
     * Referer header is the sender's to write, so anything else is ignored.
     */
    public function back(string $fallback = '/', int $status = 302): Response
    {
        $app = Application::getInstance();
        $request = $app !== null && $app->has(ServerRequestInterface::class) ? $app->make(ServerRequestInterface::class) : null;
        $referer = $request instanceof ServerRequestInterface ? $request->getHeaderLine('Referer') : '';

        return Response::redirect(
            $request instanceof ServerRequestInterface && self::isLocal($referer, $request) ? $referer : $fallback,
            $status,
        );
    }

    public static function isLocal(string $url, ServerRequestInterface $request): bool
    {
        // Browsers read "\" as "/", which turns a path into another host.
        if ($url === '' || str_contains($url, '\\') || preg_match('/[\x00-\x20]/', $url) === 1) {
            return false;
        }

        if (str_starts_with($url, '/')) {
            return !str_starts_with($url, '//');
        }

        $parts = parse_url($url);

        if ($parts === false || isset($parts['user']) || !in_array(strtolower($parts['scheme'] ?? ''), ['http', 'https'], true)) {
            return false;
        }

        $uri = $request->getUri();

        return strcasecmp($parts['host'] ?? '', $uri->getHost()) === 0
            && ($parts['port'] ?? null) === $uri->getPort();
    }
}
