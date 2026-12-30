<?php

declare(strict_types=1);

namespace Exora\Http;

use Exora\Http\Exception\ValidationException;
use Exora\Http\Message\MessageTrait;
use Exora\Http\Message\Stream;
use Exora\Http\Message\UploadedFile;
use Exora\Http\Message\Uri;
use Psr\Http\Message\ServerRequestInterface;
use Psr\Http\Message\UploadedFileInterface;
use Psr\Http\Message\UriInterface;

class Request implements ServerRequestInterface
{
    use MessageTrait;

    protected string $method = 'GET';

    protected string $requestTarget = '';

    protected UriInterface $uri;

    /** @var array<string, mixed> */
    protected array $serverParams;

    /** @var array<string, string> */
    protected array $cookieParams = [];

    /** @var array<string, mixed> */
    protected array $queryParams = [];

    /** @var array<string, mixed>|null */
    protected ?array $parsedBody = null;

    /** @var array<string, mixed> */
    protected array $uploadedFiles = [];

    /** @var array<string, mixed> */
    protected array $attributes = [];

    /**
     * @param array<string, mixed> $serverParams
     * @param array<string, mixed> $queryParams
     * @param array<string, mixed> $cookies
     * @param array<string, mixed> $files
     * @param array<string, mixed>|null $parsedBody
     * @param array<string, mixed> $serverParams
     * @param array<string, mixed> $queryParams
     */
    public function __construct(
        string $method = 'GET',
        string|UriInterface $uri = '/',
        array $serverParams = [],
        array $queryParams = [],
        array $cookies = [],
        array $files = [],
        ?array $parsedBody = null,
    ) {
        $this->method = strtoupper($method);
        $this->uri = is_string($uri) ? new Uri($uri) : $uri;
        $this->serverParams = $serverParams;
        $this->queryParams = $queryParams;
        $this->cookieParams = $cookies;
        $this->uploadedFiles = $files;
        $this->parsedBody = $parsedBody;
    }

    /**
     * Build a request from PHP superglobals.
     */
    public static function capture(): self
    {
        $server = $_SERVER;
        $method = strtoupper((string) ($server['REQUEST_METHOD'] ?? 'GET'));

        $uri = self::buildUriFromServer($server);

        $headers = self::extractHeaders($server);
        $cookies = $_COOKIE;
        $files = self::normalizeFiles($_FILES);

        $body = file_get_contents('php://input');
        $contentType = strtolower((string) ($headers['Content-Type'] ?? $headers['CONTENT_TYPE'] ?? ''));

        $parsedBody = null;
        /** @var array<string, mixed> $queryParams */
        $queryParams = $_GET;
        if (str_contains($contentType, 'application/json')) {
            $decoded = is_string($body) && $body !== '' ? json_decode($body, true) : null;
            $parsedBody = is_array($decoded) ? $decoded : null;
        } elseif ($_POST !== []) {
            $parsedBody = $_POST;
        } elseif ($method === 'POST' || str_contains($contentType, 'application/x-www-form-urlencoded')) {
            parse_str(is_string($body) ? $body : '', $parsed);
            $parsedBody = $parsed !== [] ? $parsed : null;
        }

        $request = new self($method, $uri, $server, $queryParams, $cookies, $files, $parsedBody);
        $request->setHeaders($headers);

        if (isset($server['SERVER_PROTOCOL']) && preg_match('#^HTTP/(.+)$#', (string) $server['SERVER_PROTOCOL'], $m)) {
            $request = $request->withProtocolVersion($m[1]);
        }

        if (is_string($body) && $body !== '') {
            $request = $request->withBody(Stream::fromString($body));
        }

        return $request;
    }

    /**
     * Build a request programmatically (useful for tests).
     *
     * @param array<string, mixed> $parameters
     * @param array<string, mixed> $cookies
     * @param array<string, mixed> $files
     * @param array<string, mixed> $server
     * @param array<string, mixed>|string|null $content
     */
    public static function create(
        string $uri = '/',
        string $method = 'GET',
        array $parameters = [],
        array $cookies = [],
        array $files = [],
        array $server = [],
        mixed $content = null,
    ): self {
        $method = strtoupper($method);
        $uriObject = new Uri($uri);
        $query = [];
        parse_str($uriObject->getQuery(), $parsedQuery);

        foreach ($parsedQuery as $key => $value) {
            $query[(string) $key] = $value;
        }

        $serverParams = array_merge([
            'REQUEST_METHOD' => $method,
            'REQUEST_URI' => $uri,
            'HTTP_HOST' => $uriObject->getHost() !== '' ? $uriObject->getHost() : 'localhost',
            'SERVER_PROTOCOL' => 'HTTP/1.1',
        ], $server);

        $headers = self::extractHeaders($serverParams);
        $parsedBody = null;

        if (is_array($content)) {
            $parsedBody = $content;
        } elseif (is_string($content) && $content !== '') {
            $contentType = strtolower($headers['Content-Type'] ?? '');
            if (str_contains($contentType, 'application/json') || str_starts_with(ltrim($content), '{') || str_starts_with(ltrim($content), '[')) {
                $decoded = json_decode($content, true);
                $parsedBody = is_array($decoded) ? $decoded : null;
            } else {
                parse_str($content, $parsed);
                $parsedBody = $parsed;
            }
        } elseif ($parameters !== []) {
            $parsedBody = $parameters;
        }

        $request = new self($method, $uriObject, $serverParams, $query, $cookies, $files, $parsedBody);
        $request->setHeaders($headers);

        if (is_string($content)) {
            $request = $request->withBody(Stream::fromString($content));
        }

        return $request;
    }

    public function getMethod(): string
    {
        return $this->method;
    }

    public function withMethod(string $method): static
    {
        $new = clone $this;
        $new->method = strtoupper($method);

        return $new;
    }

    public function getUri(): UriInterface
    {
        return $this->uri;
    }

    public function withUri(UriInterface $uri, bool $preserveHost = false): static
    {
        $new = clone $this;
        $new->uri = $uri;

        if (!$preserveHost || !$this->hasHeader('Host')) {
            $host = $uri->getHost();

            if ($host !== '') {
                $hostHeader = $host . ($uri->getPort() !== null ? ':' . $uri->getPort() : '');
                $new = $new->withHeader('Host', $hostHeader);
            }
        }

        return $new;
    }

    public function getRequestTarget(): string
    {
        if ($this->requestTarget !== '') {
            return $this->requestTarget;
        }

        $target = $this->uri->getPath() ?: '/';

        if ($this->uri->getQuery() !== '') {
            $target .= '?' . $this->uri->getQuery();
        }

        return $target;
    }

    public function withRequestTarget(string $requestTarget): static
    {
        $new = clone $this;
        $new->requestTarget = $requestTarget;

        return $new;
    }

    /**
     * @return array<string, mixed>
     */
    public function getServerParams(): array
    {
        return $this->serverParams;
    }

    /**
     * @return array<string, string>
     */
    public function getCookieParams(): array
    {
        return $this->cookieParams;
    }

    /**
     * @param array<string, string> $cookies
     */
    public function withCookieParams(array $cookies): static
    {
        $new = clone $this;
        $new->cookieParams = $cookies;

        return $new;
    }

    /**
     * @return array<string, mixed>
     */
    public function getQueryParams(): array
    {
        return $this->queryParams;
    }

    /**
     * @param array<string, mixed> $query
     */
    public function withQueryParams(array $query): static
    {
        $new = clone $this;
        $new->queryParams = $query;

        return $new;
    }

    /**
     * @return array<string, mixed>
     */
    public function getUploadedFiles(): array
    {
        return $this->uploadedFiles;
    }

    /**
     * @param array<string, mixed> $uploadedFiles
     */
    public function withUploadedFiles(array $uploadedFiles): static
    {
        $new = clone $this;
        $new->uploadedFiles = $uploadedFiles;

        return $new;
    }

    /**
     * @return array<string, mixed>|null
     */
    public function getParsedBody()
    {
        return $this->parsedBody;
    }

    /**
     * @param array<string, mixed>|object|null $data
     */
    public function withParsedBody($data): static
    {
        $new = clone $this;
        $new->parsedBody = is_array($data) ? $data : (is_object($data) ? (array) $data : null);

        return $new;
    }

    /**
     * @return array<string, mixed>
     */
    public function getAttributes(): array
    {
        return $this->attributes;
    }

    public function getAttribute(string $name, $default = null)
    {
        return $this->attributes[$name] ?? $default;
    }

    public function withAttribute(string $name, $value): static
    {
        $new = clone $this;
        $new->attributes[$name] = $value;

        return $new;
    }

    public function withoutAttribute(string $name): static
    {
        $new = clone $this;
        unset($new->attributes[$name]);

        return $new;
    }

    // ---------------------------------------------------------------------
    // Framework conveniences
    // ---------------------------------------------------------------------

    /**
     * Read a value from the request body (JSON or form), falling back to the query string.
     */
    public function input(?string $key = null, mixed $default = null): mixed
    {
        $data = array_merge($this->queryParams, $this->parsedBody ?? []);

        if ($key === null) {
            return $data;
        }

        return \Exora\Core\Support\Arr::get($data, $key, $default);
    }

    public function query(?string $key = null, mixed $default = null): mixed
    {
        if ($key === null) {
            return $this->queryParams;
        }

        return \Exora\Core\Support\Arr::get($this->queryParams, $key, $default);
    }

    public function file(string $key): mixed
    {
        return $this->uploadedFiles[$key] ?? null;
    }

    /**
     * @return array<string, mixed>
     */
    public function all(): array
    {
        return array_merge($this->queryParams, $this->parsedBody ?? []);
    }

    /**
     * @return array<string, mixed>
     */
    public function only(string ...$keys): array
    {
        /** @var array<string, mixed> $result */
        $result = \Exora\Core\Support\Arr::only($this->all(), array_values($keys));

        return $result;
    }

    /**
     * @param list<string> $keys
     * @return array<string, mixed>
     */
    public function except(array $keys): array
    {
        return \Exora\Core\Support\Arr::except($this->all(), $keys);
    }

    public function has(string $key): bool
    {
        return \Exora\Core\Support\Arr::has($this->all(), $key);
    }

    public function header(string $key, ?string $default = null): ?string
    {
        $line = $this->getHeaderLine($key);

        return $line !== '' ? $line : $default;
    }

    public function bearerToken(): ?string
    {
        $header = $this->header('Authorization', '');

        if ($header !== null && preg_match('/Bearer\s+(.+)$/i', $header, $matches)) {
            return trim($matches[1]);
        }

        return null;
    }

    public function path(): string
    {
        $path = $this->uri->getPath();

        if ($path === '') {
            return '/';
        }

        // Normalise: collapse duplicate slashes, strip trailing slash (except root).
        $path = '/' . trim($path, '/');

        return $path === '/' ? '/' : rtrim($path, '/');
    }

    public function url(): string
    {
        return rtrim($this->uri->__toString(), '/');
    }

    public function fullUrl(): string
    {
        $query = $this->uri->getQuery();

        return $this->url() . ($query !== '' ? '?' . $query : '');
    }

    public function isJson(): bool
    {
        $contentType = strtolower($this->getHeaderLine('Content-Type'));

        return str_contains($contentType, '/json') || str_contains($contentType, '+json');
    }

    /**
     * Whether the client expects a JSON response (Accept header or XHR).
     */
    public function expectsJson(): bool
    {
        $accept = strtolower($this->getHeaderLine('Accept'));

        if ($accept === '') {
            return $this->isJson() || $this->ajax();
        }

        if (str_contains($accept, 'application/json') || str_contains($accept, '+json')) {
            return true;
        }

        if (str_contains($accept, 'text/html')) {
            return false;
        }

        return $this->ajax() || $this->isJson();
    }

    public function wantsJson(): bool
    {
        return $this->expectsJson();
    }

    public function ajax(): bool
    {
        return strtolower($this->getHeaderLine('X-Requested-With')) === 'xmlhttprequest';
    }

    public function isMethod(string $method): bool
    {
        return $this->method === strtoupper($method);
    }

    public function secure(): bool
    {
        return $this->uri->getScheme() === 'https'
            || strtolower($this->getHeaderLine('X-Forwarded-Proto')) === 'https';
    }

    public function ip(): string
    {
        // Set by TrustedProxies when the connection comes from a proxy.
        return (string) ($this->getAttribute('client_ip') ?? $this->serverParams['REMOTE_ADDR'] ?? '127.0.0.1');
    }

    public function userAgent(): string
    {
        return $this->getHeaderLine('User-Agent');
    }

    /**
     * Placeholder for the Validation layer (phase 3). A validator resolver can be
     * bound in the container under "validator"; when absent, a LogicException explains
     * that validation is not installed yet.
     *
     * @param array<string, mixed> $rules
     * @param array<string, string> $messages
     * @param array<string, string> $attributes names used in the messages
     * @return array<string, mixed>
     */
    public function validate(array $rules, array $messages = [], array $attributes = []): array
    {
        $app = \Exora\Core\Application::getInstance();

        if ($app !== null && $app->has('validator')) {
            /** @var callable $validator */
            $validator = $app->make('validator');

            // Uploads are input too; a file box left empty is not.
            $files = array_filter($this->uploadedFiles, static fn (mixed $file): bool => !$file instanceof \Psr\Http\Message\UploadedFileInterface || $file->getError() !== UPLOAD_ERR_NO_FILE);

            return (array) $validator($files + $this->all(), $rules, $messages, $attributes);
        }

        throw new ValidationException('Validation is not available. Register ValidationServiceProvider.');
    }

    /**
     * @param array<string, mixed> $server
     */
    protected static function buildUriFromServer(array $server): Uri
    {
        $scheme = (!empty($server['HTTPS']) && $server['HTTPS'] !== 'off') ? 'https' : 'http';
        $host = (string) ($server['HTTP_HOST'] ?? $server['SERVER_NAME'] ?? 'localhost');

        // The Host header is whatever the sender typed.
        if (preg_match('/^(\[[0-9A-Fa-f:.]+\]|[A-Za-z0-9._-]+)(:([0-9]{1,4}|[1-5][0-9]{4}))?$/', $host) !== 1) {
            $host = (string) ($server['SERVER_NAME'] ?? '');
            $host = preg_match('/^[A-Za-z0-9._-]+$/', $host) === 1 ? $host : 'localhost';
        }
        $requestUri = (string) ($server['REQUEST_URI'] ?? '/');

        if (preg_match('#^[a-z][a-z0-9+.-]*://#i', $requestUri)) {
            return new Uri($requestUri);
        }

        return new Uri($scheme . '://' . $host . '/' . ltrim($requestUri, '/'));
    }

    /**
     * @param array<string, mixed> $server
     * @return array<string, string>
     */
    protected static function extractHeaders(array $server): array
    {
        $headers = [];

        foreach ($server as $key => $value) {
            if (!is_string($key) || !is_scalar($value)) {
                continue;
            }

            if (str_starts_with($key, 'HTTP_')) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', substr($key, 5)))));
                $headers[$name] = (string) $value;
            } elseif (in_array($key, ['CONTENT_TYPE', 'CONTENT_LENGTH'], true)) {
                $name = str_replace(' ', '-', ucwords(strtolower(str_replace('_', ' ', $key))));
                $headers[$name] = (string) $value;
            }
        }

        return $headers;
    }

    /**
     * Normalise $_FILES style arrays into UploadedFile instances.
     *
     * @param array<string, mixed> $files
     * @return array<string, mixed>
     */
    protected static function normalizeFiles(array $files): array
    {
        $normalized = [];

        foreach ($files as $key => $file) {
            if ($file instanceof UploadedFileInterface) {
                $normalized[$key] = $file;
                continue;
            }

            if (!is_array($file)) {
                continue;
            }

            if (isset($file['error']) && is_array($file['error'])) {
                $normalized[$key] = self::normalizeNested($file);
                continue;
            }

            $normalized[$key] = new UploadedFile(
                isset($file['tmp_name']) && is_string($file['tmp_name']) ? $file['tmp_name'] : null,
                (string) ($file['name'] ?? ''),
                (string) ($file['type'] ?? ''),
                (int) ($file['size'] ?? 0),
                (int) ($file['error'] ?? UPLOAD_ERR_OK),
            );
        }

        return $normalized;
    }

    /**
     * @param array<string, mixed> $file
     * @return array<string, mixed>
     */
    protected static function normalizeNested(array $file): array
    {
        $result = [];

        foreach (array_keys((array) $file['error']) as $key) {
            $entry = [
                'name' => $file['name'][$key] ?? '',
                'type' => $file['type'][$key] ?? '',
                'tmp_name' => $file['tmp_name'][$key] ?? null,
                'size' => $file['size'][$key] ?? 0,
                'error' => $file['error'][$key] ?? UPLOAD_ERR_OK,
            ];

            if (is_array($entry['error'])) {
                $result[$key] = self::normalizeNested($entry);
                continue;
            }

            $result[$key] = new UploadedFile(
                is_string($entry['tmp_name']) ? $entry['tmp_name'] : null,
                (string) $entry['name'],
                (string) $entry['type'],
                (int) $entry['size'],
                (int) $entry['error'],
            );
        }

        return $result;
    }
}
