<?php

declare(strict_types=1);

namespace Exora\Http;

use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * Lets pages on other domains call the API. Closed until config/cors.php names
 * the domains.
 */
class Cors
{
    /** @var list<string> */
    private array $origins;

    /** @var list<string> */
    private array $paths;

    /**
     * @param array<string, mixed> $config of config/cors.php
     */
    public function __construct(private readonly array $config)
    {
        $this->origins = array_values(array_filter(array_map(
            static fn (mixed $origin): string => rtrim(trim((string) $origin), '/'),
            (array) ($config['origins'] ?? []),
        )));
        $this->paths = array_values(array_map(
            static fn (mixed $path): string => '/' . trim((string) $path, '/'),
            (array) ($config['paths'] ?? ['/api']),
        ));
    }

    /**
     * The answer to the browser's question before the real request, or null
     * when this is not one that may be answered.
     */
    public function preflight(ServerRequestInterface $request): ?ResponseInterface
    {
        if ($request->getMethod() !== 'OPTIONS'
            || !$request->hasHeader('Access-Control-Request-Method')
            || $this->allowed($request) === null) {
            return null;
        }

        return $this->apply($request, Response::make('', 204))
            ->withHeader('Access-Control-Allow-Methods', implode(', ', (array) ($this->config['methods'] ?? ['GET', 'POST', 'PUT', 'PATCH', 'DELETE'])))
            ->withHeader('Access-Control-Allow-Headers', implode(', ', (array) ($this->config['headers'] ?? ['Accept', 'Authorization', 'Content-Type', 'X-Requested-With'])))
            ->withHeader('Access-Control-Max-Age', (string) (int) ($this->config['max_age'] ?? 600));
    }

    public function apply(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        if ($this->origins === [] || !$this->covers($request)) {
            return $response;
        }

        // Caches must not give one domain's answer to another.
        $response = $response->withAddedHeader('Vary', 'Origin');
        $allowed = $this->allowed($request);

        if ($allowed === null) {
            return $response;
        }

        $response = $response->withHeader('Access-Control-Allow-Origin', $allowed);

        // Never for "*": that would let any site act as the visitor.
        if ($allowed !== '*' && ($this->config['credentials'] ?? false) === true) {
            $response = $response->withHeader('Access-Control-Allow-Credentials', 'true');
        }

        return $response;
    }

    private function covers(ServerRequestInterface $request): bool
    {
        $path = '/' . trim($request->getUri()->getPath(), '/');

        foreach ($this->paths as $prefix) {
            if ($prefix === '/' || $path === $prefix || str_starts_with($path, $prefix . '/')) {
                return true;
            }
        }

        return false;
    }

    /**
     * What Access-Control-Allow-Origin should say, or null to refuse.
     */
    private function allowed(ServerRequestInterface $request): ?string
    {
        $origin = $request->getHeaderLine('Origin');

        // "null" is sent by sandboxed frames and local files of anyone.
        if ($origin === '' || $origin === 'null' || !$this->covers($request)) {
            return null;
        }

        if (in_array($origin, $this->origins, true)) {
            return $origin;
        }

        return in_array('*', $this->origins, true) ? '*' : null;
    }
}
