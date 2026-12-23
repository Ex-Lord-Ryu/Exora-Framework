<?php

declare(strict_types=1);

namespace Exora\Auth;

/**
 * Contract for a user model that can be authenticated.
 */
interface Authenticatable
{
    public function getAuthIdentifier(): mixed;

    public function getAuthPassword(): string;

    public function getAuthPasswordName(): string;

    public function getRememberToken(): ?string;

    public function setRememberToken(?string $token): void;
}
