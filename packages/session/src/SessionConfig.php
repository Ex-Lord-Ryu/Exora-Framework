<?php

declare(strict_types=1);

namespace Exora\Session;

class SessionConfig
{
    public function __construct(
        public string $cookie = 'exora_session',
        public string $path = '/',
        public string $domain = '',
        public ?bool $secure = null, // null = only over HTTPS
        public string $sameSite = 'Lax',
        public int $lifetime = 120, // minutes
        public string $driver = 'file',
        public string $files = '',
        public string $csrfCookie = 'XSRF-TOKEN',
        public string $csrfHeader = 'X-CSRF-TOKEN',
        public int $gcChance = 2, // percent of requests that collect expired sessions
        public int $absoluteLifetime = 10080, // minutes since sign-in; 0 = no limit
    ) {
    }

    /**
     * @param array<string, mixed> $config
     */
    public static function fromArray(array $config): self
    {
        $secure = $config['secure'] ?? null;

        return new self(
            cookie: (string) ($config['cookie'] ?? 'exora_session'),
            path: (string) ($config['path'] ?? '/'),
            domain: (string) ($config['domain'] ?? ''),
            secure: $secure === null || $secure === '' ? null : (bool) $secure,
            sameSite: (string) ($config['same_site'] ?? 'Lax'),
            lifetime: (int) ($config['lifetime'] ?? 120),
            driver: (string) ($config['driver'] ?? 'file'),
            files: (string) ($config['files'] ?? ''),
            csrfCookie: (string) ($config['csrf_cookie'] ?? 'XSRF-TOKEN'),
            csrfHeader: (string) ($config['csrf_header'] ?? 'X-CSRF-TOKEN'),
            gcChance: (int) ($config['gc_chance'] ?? 2),
            absoluteLifetime: (int) ($config['absolute_lifetime'] ?? 10080),
        );
    }
}
