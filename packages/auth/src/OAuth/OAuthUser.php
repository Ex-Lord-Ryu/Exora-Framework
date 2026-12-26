<?php

declare(strict_types=1);

namespace Exora\Auth\OAuth;

/**
 * Who the other service says signed in. $email is set only when that service
 * has verified it, so it may be trusted as theirs.
 */
final class OAuthUser
{
    /**
     * @param array<string, mixed> $context what was given to begin()
     */
    public function __construct(
        public readonly string $provider,
        public readonly string $id,
        public readonly ?string $email,
        public readonly string $name,
        public readonly array $context = [],
    ) {
    }
}
