<?php

declare(strict_types=1);

namespace Exora\Console;

class Input
{
    /** @var list<string> */
    protected array $arguments = [];

    /** @var array<string, string|bool> */
    protected array $options = [];

    /**
     * @param list<string> $argv raw argv including the script name at index 0
     */
    public function __construct(array $argv)
    {
        foreach (array_slice($argv, 1) as $token) {
            if (str_starts_with($token, '--')) {
                $this->parseOption(substr($token, 2));
            } elseif (str_starts_with($token, '-') && strlen($token) > 1) {
                $this->parseOption(substr($token, 1));
            } else {
                $this->arguments[] = $token;
            }
        }
    }

    protected function parseOption(string $token): void
    {
        if (str_contains($token, '=')) {
            [$name, $value] = explode('=', $token, 2);
            $this->options[$name] = $value;

            return;
        }

        $this->options[$token] = true;
    }

    public function argument(int $index, mixed $default = null): mixed
    {
        return $this->arguments[$index] ?? $default;
    }

    /**
     * @return list<string>
     */
    public function arguments(): array
    {
        return $this->arguments;
    }

    public function option(string $name, mixed $default = null): mixed
    {
        return $this->options[$name] ?? $default;
    }

    public function hasOption(string $name): bool
    {
        return array_key_exists($name, $this->options);
    }

    /**
     * @return array<string, string|bool>
     */
    public function options(): array
    {
        return $this->options;
    }
}
