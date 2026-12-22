<?php

declare(strict_types=1);

namespace Exora\Http\Message;

use Psr\Http\Message\StreamInterface;

/**
 * Shared header/protocol/body behaviour for Request and Response.
 */
trait MessageTrait
{
    protected string $protocolVersion = '1.1';

    /** @var array<string, list<string>> */
    protected array $headers = [];

    /** @var array<string, string> lowercased name => canonical name */
    protected array $headerNames = [];

    protected ?StreamInterface $body = null;

    public function getProtocolVersion(): string
    {
        return $this->protocolVersion;
    }

    public function withProtocolVersion(string $version): static
    {
        $new = clone $this;
        $new->protocolVersion = $version;

        return $new;
    }

    /**
     * @return array<string, list<string>>
     */
    public function getHeaders(): array
    {
        return $this->headers;
    }

    public function hasHeader(string $name): bool
    {
        return isset($this->headerNames[strtolower($name)]);
    }

    /**
     * @return list<string>
     */
    public function getHeader(string $name): array
    {
        $lower = strtolower($name);

        if (!isset($this->headerNames[$lower])) {
            return [];
        }

        return $this->headers[$this->headerNames[$lower]] ?? [];
    }

    public function getHeaderLine(string $name): string
    {
        return implode(', ', $this->getHeader($name));
    }

    /**
     * @param string|list<string> $value
     */
    public function withHeader(string $name, $value): static
    {
        $new = clone $this;
        $new->removeHeader($name);
        $new->setHeader($name, $value);

        return $new;
    }

    /**
     * @param string|list<string> $value
     */
    public function withAddedHeader(string $name, $value): static
    {
        $new = clone $this;
        $values = is_array($value) ? $value : [$value];
        $lower = strtolower($name);
        $canonical = $new->headerNames[$lower] ?? $name;
        $new->headerNames[$lower] = $canonical;
        $new->headers[$canonical] = [...($new->headers[$canonical] ?? []), ...array_values(array_map('strval', $values))];

        return $new;
    }

    public function withoutHeader(string $name): static
    {
        $new = clone $this;
        $new->removeHeader($name);

        return $new;
    }

    public function getBody(): StreamInterface
    {
        return $this->body ??= Stream::fromString();
    }

    public function withBody(StreamInterface $body): static
    {
        $new = clone $this;
        $new->body = $body;

        return $new;
    }

    /**
     * @param string|list<string> $value
     */
    protected function setHeader(string $name, $value): void
    {
        $values = is_array($value) ? $value : [$value];
        $lower = strtolower($name);
        $this->headerNames[$lower] = $name;
        $this->headers[$name] = array_values(array_map('strval', $values));
    }

    protected function removeHeader(string $name): void
    {
        $lower = strtolower($name);
        $canonical = $this->headerNames[$lower] ?? null;

        if ($canonical !== null) {
            unset($this->headers[$canonical], $this->headerNames[$lower]);
        }
    }

    /**
     * @param array<string, string|list<string>> $headers
     */
    protected function setHeaders(array $headers): void
    {
        foreach ($headers as $name => $value) {
            $this->removeHeader($name);
            $this->setHeader($name, $value);
        }
    }
}
