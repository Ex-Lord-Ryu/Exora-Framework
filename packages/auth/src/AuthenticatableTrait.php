<?php

declare(strict_types=1);

namespace Exora\Auth;

/**
 * Default implementation of Authenticatable for Eloquent-like models.
 * The host class must provide getAttribute()/setAttribute() and getKey().
 */
trait AuthenticatableTrait
{
    public function getAuthIdentifier(): mixed
    {
        return $this->getKey();
    }

    public function getAuthPassword(): string
    {
        $password = $this->getAttribute($this->getAuthPasswordName());

        return is_string($password) ? $password : '';
    }

    public function getAuthPasswordName(): string
    {
        return 'password';
    }

    public function getRememberToken(): ?string
    {
        $token = $this->getAttribute('remember_token');

        return is_string($token) ? $token : null;
    }

    public function setRememberToken(?string $token): void
    {
        $this->setAttribute('remember_token', $token);
    }
}
