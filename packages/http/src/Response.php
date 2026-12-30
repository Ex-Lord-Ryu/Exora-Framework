<?php

declare(strict_types=1);

namespace Exora\Http;

use Exora\Http\Message\MessageTrait;
use Exora\Http\Message\Stream;
use Psr\Http\Message\ResponseInterface;
use Psr\Http\Message\StreamInterface;

class Response implements ResponseInterface
{
    use MessageTrait;

    protected int $statusCode;

    protected string $reasonPhrase = '';

    /** @var iterable<string>|null */
    protected ?iterable $streamChunks = null;

    /** Writes the body of a stream() response; not run until it is needed. */
    protected ?\Closure $writer = null;

    /** @var array<int, string> */
    public const PHRASES = [
        100 => 'Continue',
        101 => 'Switching Protocols',
        200 => 'OK',
        201 => 'Created',
        202 => 'Accepted',
        204 => 'No Content',
        206 => 'Partial Content',
        301 => 'Moved Permanently',
        302 => 'Found',
        303 => 'See Other',
        304 => 'Not Modified',
        307 => 'Temporary Redirect',
        308 => 'Permanent Redirect',
        400 => 'Bad Request',
        401 => 'Unauthorized',
        402 => 'Payment Required',
        403 => 'Forbidden',
        404 => 'Not Found',
        405 => 'Method Not Allowed',
        406 => 'Not Acceptable',
        409 => 'Conflict',
        410 => 'Gone',
        413 => 'Payload Too Large',
        415 => 'Unsupported Media Type',
        419 => 'Page Expired',
        422 => 'Unprocessable Content',
        429 => 'Too Many Requests',
        500 => 'Internal Server Error',
        501 => 'Not Implemented',
        502 => 'Bad Gateway',
        503 => 'Service Unavailable',
        504 => 'Gateway Timeout',
    ];

    /**
     * @param array<string, string|list<string>> $headers
     */
    public function __construct(
        string $content = '',
        int $status = 200,
        array $headers = [],
        ?string $reason = null,
    ) {
        $this->statusCode = $status;
        $this->reasonPhrase = $reason ?? (self::PHRASES[$status] ?? '');
        $this->setHeaders($headers);

        if ($content !== '') {
            $this->body = Stream::fromString($content);
        }
    }

    public function getStatusCode(): int
    {
        return $this->statusCode;
    }

    public function withStatus(int $code, string $reasonPhrase = ''): static
    {
        $new = clone $this;
        $new->statusCode = $code;
        $new->reasonPhrase = $reasonPhrase !== '' ? $reasonPhrase : (self::PHRASES[$code] ?? '');

        return $new;
    }

    public function getReasonPhrase(): string
    {
        return $this->reasonPhrase;
    }

    // ---------------------------------------------------------------------
    // Factories
    // ---------------------------------------------------------------------

    /**
     * @param array<string, string|list<string>> $headers
     */
    public static function make(string $content = '', int $status = 200, array $headers = []): self
    {
        if (!self::hasHeaderKey($headers, 'Content-Type')) {
            $headers['Content-Type'] = 'text/html; charset=UTF-8';
        }

        return new self($content, $status, $headers);
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    public static function json(mixed $data, int $status = 200, array $headers = [], int $options = 0): self
    {
        $json = json_encode($data, $options | JSON_THROW_ON_ERROR);
        $headers['Content-Type'] = 'application/json; charset=UTF-8';

        return new self($json, $status, $headers);
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    public static function noContent(int $status = 204, array $headers = []): self
    {
        return new self('', $status, $headers);
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    public static function redirect(string $location, int $status = 302, array $headers = []): self
    {
        $headers['Location'] = $location;

        return new self('', $status, $headers);
    }

    /**
     * A file the browser saves (or shows, with $inline) under this name.
     */
    public static function download(string $content, string $filename, string $type = 'application/octet-stream', bool $inline = false): self
    {
        // No path parts or control characters: the name goes into a header.
        $name = (string) preg_replace('#[\x00-\x1F\x7F/\\\\"]+#', '_', $filename);
        $ascii = (string) preg_replace('/[^A-Za-z0-9._ -]+/', '_', $name);

        return new self($content, 200, [
            'Content-Type' => $type,
            'Content-Disposition' => sprintf(
                "%s; filename=\"%s\"; filename*=UTF-8''%s",
                $inline ? 'inline' : 'attachment',
                $ascii,
                rawurlencode($name),
            ),
            'X-Content-Type-Options' => 'nosniff',
            'Cache-Control' => 'private, no-store',
        ]);
    }

    /**
     * Create a streaming response from a callable that receives an output stream
     * and writes chunks to it. It runs while the response is sent, after the
     * headers and after the session was saved, and cannot seek in the stream.
     *
     * @param callable(resource): void $callback
     * @param array<string, string|list<string>> $headers
     */
    public static function stream(callable $callback, int $status = 200, array $headers = []): self
    {
        $response = new self('', $status, $headers);
        $response->writer = \Closure::fromCallable($callback);

        return $response;
    }

    /**
     * Create a response whose body is a generator of string chunks. When the
     * response is sent, chunks are flushed one by one.
     *
     * @param iterable<string> $chunks
     * @param array<string, string|list<string>> $headers
     */
    public static function eventStream(iterable $chunks, int $status = 200, array $headers = []): self
    {
        $headers['Content-Type'] ??= 'text/event-stream';
        $headers['Cache-Control'] ??= 'no-cache';
        $headers['X-Accel-Buffering'] ??= 'no';

        $response = new self('', $status, $headers);
        $response->streamChunks = $chunks;

        return $response;
    }

    /**
     * @return iterable<string>|null
     */
    public function getStreamChunks(): ?iterable
    {
        return $this->streamChunks;
    }

    public function getBody(): StreamInterface
    {
        if ($this->body === null && $this->writer !== null) {
            // Someone wants the whole body now: collect what would be sent.
            $resource = fopen('php://temp', 'r+b');

            if ($resource === false) {
                throw new \RuntimeException('Unable to open temporary stream for streaming response.');
            }

            ($this->writer)($resource);
            rewind($resource);
            $this->body = new Stream($resource);
        }

        return $this->body ??= Stream::fromString();
    }

    public function withBody(StreamInterface $body): static
    {
        $new = clone $this;
        $new->body = $body;
        $new->writer = null;

        return $new;
    }

    public function sendHeaders(): static
    {
        if (headers_sent()) {
            return $this;
        }

        http_response_code($this->statusCode);
        // Which PHP version runs here is nobody's business.
        header_remove('X-Powered-By');

        foreach ($this->headers as $name => $values) {
            foreach ($values as $value) {
                header($name . ': ' . $value, false);
            }
        }

        return $this;
    }

    public function sendBody(): static
    {
        if ($this->streamChunks !== null) {
            foreach ($this->streamChunks as $chunk) {
                echo $chunk;

                if (ob_get_level() > 0) {
                    @ob_flush();
                }

                @flush();
            }

            return $this;
        }

        if ($this->writer !== null && $this->body === null) {
            $output = fopen('php://output', 'wb');

            if ($output !== false) {
                ($this->writer)($output);
                fclose($output);
            }

            return $this;
        }

        $body = $this->getBody();

        if ($body->isSeekable()) {
            $body->rewind();
        }

        while (!$body->eof()) {
            echo $body->read(8192);
        }

        return $this;
    }

    public function send(): static
    {
        $this->sendHeaders();
        $this->sendBody();

        return $this;
    }

    /**
     * @param array<string, mixed> $headers
     */
    protected static function hasHeaderKey(array $headers, string $name): bool
    {
        foreach (array_keys($headers) as $key) {
            if (strtolower((string) $key) === strtolower($name)) {
                return true;
            }
        }

        return false;
    }
}
