<?php

declare(strict_types=1);

namespace Exora\Validation;

use JsonSerializable;

class MessageBag implements JsonSerializable
{
    /** @var array<string, list<string>> */
    protected array $messages = [];

    /**
     * @param array<string, list<string>> $messages
     */
    public function __construct(array $messages = [])
    {
        foreach ($messages as $key => $items) {
            foreach ((array) $items as $item) {
                $this->messages[(string) $key][] = (string) $item;
            }
        }
    }

    public function add(string $key, string $message): void
    {
        if (!isset($this->messages[$key])) {
            $this->messages[$key] = [];
        }

        if (!in_array($message, $this->messages[$key], true)) {
            $this->messages[$key][] = $message;
        }
    }

    public function has(string $key): bool
    {
        return isset($this->messages[$key]) && $this->messages[$key] !== [];
    }

    public function first(?string $key = null, ?string $default = null): ?string
    {
        if ($key !== null) {
            return $this->messages[$key][0] ?? $default;
        }

        foreach ($this->messages as $items) {
            if ($items !== []) {
                return $items[0];
            }
        }

        return $default;
    }

    /**
     * @return list<string>
     */
    public function get(string $key): array
    {
        return $this->messages[$key] ?? [];
    }

    /**
     * @return array<string, list<string>>
     */
    public function all(): array
    {
        return $this->messages;
    }

    /**
     * @return list<string>
     */
    public function keys(): array
    {
        return array_keys($this->messages);
    }

    public function isEmpty(): bool
    {
        return $this->messages === [];
    }

    public function any(): bool
    {
        return !$this->isEmpty();
    }

    /**
     * @return array<string, list<string>>
     */
    public function toArray(): array
    {
        return $this->messages;
    }

    /**
     * @return array<string, list<string>>
     */
    public function jsonSerialize(): array
    {
        return $this->messages;
    }
}
