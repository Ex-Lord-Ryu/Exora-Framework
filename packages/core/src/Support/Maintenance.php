<?php

declare(strict_types=1);

namespace Exora\Core\Support;

/**
 * "php exora down": the state is a file, so it needs no database or cache.
 * Only a hash of the secret is kept.
 */
class Maintenance
{
    public const COOKIE = 'exora_down';

    public function __construct(private readonly string $basePath)
    {
    }

    public function path(): string
    {
        return $this->basePath . DIRECTORY_SEPARATOR . 'storage' . DIRECTORY_SEPARATOR . 'down.json';
    }

    public function active(): bool
    {
        return is_file($this->path());
    }

    public function start(string $secret, int $retry): void
    {
        if (!is_dir(dirname($this->path()))) {
            mkdir(dirname($this->path()), 0775, true);
        }

        file_put_contents($this->path(), json_encode([
            'secret' => hash('sha256', $secret),
            'retry' => $retry,
        ], JSON_THROW_ON_ERROR), LOCK_EX);
    }

    public function stop(): bool
    {
        return $this->active() && unlink($this->path());
    }

    public function retry(): int
    {
        return max(0, (int) ($this->read()['retry'] ?? 0));
    }

    /**
     * A file that cannot be read keeps everyone out rather than letting all in.
     */
    public function matches(string $secret): bool
    {
        $hash = $this->read()['secret'] ?? null;

        return is_string($hash) && $secret !== '' && hash_equals($hash, hash('sha256', $secret));
    }

    /**
     * The value of the cookie that lets one browser through. A new secret
     * makes the old cookies useless.
     */
    public function pass(): string
    {
        return hash_hmac('sha256', self::COOKIE, (string) ($this->read()['secret'] ?? random_bytes(16)));
    }

    public function passes(string $cookie): bool
    {
        return $cookie !== '' && hash_equals($this->pass(), $cookie);
    }

    /**
     * @return array<string, mixed>
     */
    private function read(): array
    {
        $data = $this->active() ? json_decode((string) file_get_contents($this->path()), true) : null;

        return is_array($data) ? $data : [];
    }
}
