<?php

declare(strict_types=1);

namespace Exora\Session\Middleware;

use Closure;
use Exora\Core\Container\Container;
use Exora\Session\Csrf;
use Exora\Session\Session;
use Exora\Session\SessionConfig;
use Exora\Session\TokenMismatchException;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\ServerRequestInterface;

/**
 * CSRF protection for web routes. Safe methods (GET, HEAD, OPTIONS) are
 * skipped; state-changing methods require a matching token in:
 *   - the "_token" body field, or
 *   - the X-CSRF-TOKEN / X-XSRF-TOKEN header.
 * Cookies are never accepted: the browser sends them on its own.
 */
class VerifyCsrfToken
{
    /** @var list<string> */
    protected array $except = [];

    /**
     * @param list<string> $except
     */
    public function __construct(protected Container $container, array $except = [])
    {
        $this->except = array_values(array_map('strval', $except));
    }

    public function handle(ServerRequestInterface $request, Closure $next): ResponseInterface
    {
        if ($this->isReading($request) || $this->inExceptArray($request) || $this->tokensMatch($request)) {
            /** @var ResponseInterface $response */
            $response = $next($request);

            return $this->addCsrfCookie($request, $response);
        }

        throw new TokenMismatchException('CSRF token mismatch.');
    }

    /**
     * The token as a cookie that scripts can read, so the JavaScript client can
     * send it back as a header. The cookie itself is never accepted as proof.
     */
    private function addCsrfCookie(ServerRequestInterface $request, ResponseInterface $response): ResponseInterface
    {
        $config = $this->container->make(SessionConfig::class);
        $csrf = $this->container->make(Csrf::class);

        if (!$config instanceof SessionConfig || !$csrf instanceof Csrf) {
            return $response;
        }

        // Read after the request: signing in gives a new token.
        $parts = [
            $config->csrfCookie . '=' . $csrf->token(),
            'Max-Age=' . $config->lifetime * 60,
            'Path=' . $config->path,
            'SameSite=' . $config->sameSite,
        ];

        if (preg_match('/^\.?[A-Za-z0-9-]+(\.[A-Za-z0-9-]+)*$/', $config->domain) === 1) {
            $parts[] = 'Domain=' . $config->domain;
        }

        $https = $request->getUri()->getScheme() === 'https'
            || strtolower($request->getHeaderLine('X-Forwarded-Proto')) === 'https';

        if ($config->secure ?? $https) {
            $parts[] = 'Secure';
        }

        return $response->withAddedHeader('Set-Cookie', implode('; ', $parts));
    }

    protected function isReading(ServerRequestInterface $request): bool
    {
        return in_array(strtoupper($request->getMethod()), ['GET', 'HEAD', 'OPTIONS'], true);
    }

    protected function inExceptArray(ServerRequestInterface $request): bool
    {
        $path = '/' . trim($request->getUri()->getPath(), '/');

        foreach ($this->except as $except) {
            $pattern = '/' . trim($except, '/');

            if ($pattern === '/' . trim($except, '/') && (str_ends_with($except, '*') || $except === '/')) {
                // wildcard support: "api/*"
            }

            if ($pattern === $path || str_ends_with($except, '*') && str_starts_with($path, rtrim($pattern, '*'))) {
                return true;
            }
        }

        return false;
    }

    protected function tokensMatch(ServerRequestInterface $request): bool
    {
        $session = $this->container->make(Session::class);
        $csrf = $this->container->make(Csrf::class);

        if (!$session instanceof Session || !$csrf instanceof Csrf) {
            return false;
        }

        $token = $this->getTokenFromRequest($request);

        return $csrf->verify($token);
    }

    protected function getTokenFromRequest(ServerRequestInterface $request): ?string
    {
        $config = $this->container->make(SessionConfig::class);
        $header = $config instanceof SessionConfig ? $config->csrfHeader : 'X-CSRF-TOKEN';

        if ($request->hasHeader($header)) {
            return $request->getHeaderLine($header);
        }

        if ($request->hasHeader('X-XSRF-TOKEN')) {
            return $request->getHeaderLine('X-XSRF-TOKEN');
        }

        $body = $request->getParsedBody();

        if (is_array($body) && isset($body['_token']) && is_string($body['_token'])) {
            return $body['_token'];
        }

        if ($request instanceof \Exora\Http\Request) {
            $input = $request->input('_token');

            if (is_string($input)) {
                return $input;
            }
        }

        return null;
    }
}
