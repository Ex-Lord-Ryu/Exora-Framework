<?php

declare(strict_types=1);

namespace Exora\Auth;

interface UserProvider
{
    public function retrieveById(mixed $id): ?Authenticatable;

    /**
     * @param array<string, mixed> $credentials
     */
    public function retrieveByCredentials(array $credentials): ?Authenticatable;

    /**
     * @param array<string, mixed> $credentials
     */
    public function validateCredentials(Authenticatable $user, array $credentials): bool;

    public function rehashPasswordIfRequired(Authenticatable $user, string $password): void;

    /**
     * Look up a user by an API token (plain token string).
     */
    public function retrieveByToken(string $token): ?Authenticatable;
}
