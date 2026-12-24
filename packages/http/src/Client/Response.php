<?php

declare(strict_types=1);

namespace Exora\Http\Client;

/**
 * What the other side answered.
 */
class Response
{
    /**
     * @param array<string, list<string>> $headers names in small letters
     */
    public function __construct(
        private readonly int $status,
        private readonly string $body = '',
        private readonly array $headers = [],
    ) {
    }

    public function status(): int
    {
        return $this->status;
    }

    public function successful(): bool
    {
        return $this->status >= 200 && $this->status < 300;
    }

    public function failed(): bool
    {
        return $this->status >= 400;
    }

    public function body(): string
    {
        return $this->body;
    }

    /**
     * The decoded JSON, or one value of it: json('data.0.name'). Null when the
     * body is not JSON.
     */
    public function json(?string $key = null, mixed $default = null): mixed
    {
        $data = json_decode($this->body, true);

        if ($key === null) {
            return $data;
        }

        foreach (explode('.', $key) as $part) {
            if (!is_array($data) || !array_key_exists($part, $data)) {
                return $default;
            }

            $data = $data[$part];
        }

        return $data;
    }

    public function header(string $name): string
    {
        return implode(', ', $this->headers[strtolower($name)] ?? []);
    }

    /**
     * Stop with an exception on 4xx and 5xx.
     */
    public function throw(): static
    {
        if ($this->failed()) {
            throw new RequestException($this);
        }

        return $this;
    }
}
