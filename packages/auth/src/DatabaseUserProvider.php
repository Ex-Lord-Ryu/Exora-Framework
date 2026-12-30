<?php

declare(strict_types=1);

namespace Exora\Auth;

/**
 * Database-backed user provider.
 *
 * Users are stored in a table (default "users") with columns:
 *   id, name, email, password, remember_token, api_token (hashed), created_at, updated_at
 *
 * The provider is intentionally simple and works with any PDO table shape; the
 * model class is only used to instantiate a light user object.
 */
class DatabaseUserProvider implements UserProvider
{
    /**
     * @param \Exora\Database\Connection $connection
     * @param class-string<User> $userClass
     */
    public function __construct(
        protected \Exora\Database\Connection $connection,
        protected string $table = 'users',
        protected string $userClass = User::class,
    ) {
    }

    public function retrieveById(mixed $id): ?Authenticatable
    {
        $row = $this->connection->table($this->table)->where('id', '=', $id)->first();

        return $row !== null ? $this->hydrate($row) : null;
    }

    /**
     * @param array<string, mixed> $credentials
     */
    public function retrieveByCredentials(array $credentials): ?Authenticatable
    {
        unset($credentials['password']);

        // Without something to look for, the first user would be "found".
        if ($credentials === [] || in_array(null, $credentials, true)) {
            return null;
        }

        $query = $this->connection->table($this->table);

        foreach ($credentials as $key => $value) {
            if (!is_string($key)) {
                return null;
            }

            $query->where($key, '=', $value);
        }

        $row = $query->first();

        return $row !== null ? $this->hydrate($row) : null;
    }

    /**
     * @param array<string, mixed> $credentials
     */
    public function validateCredentials(Authenticatable $user, array $credentials): bool
    {
        $password = $credentials['password'] ?? null;

        if (!is_string($password) || $password === '') {
            return false;
        }

        return Hash::check($password, $user->getAuthPassword());
    }

    public function rehashPasswordIfRequired(Authenticatable $user, string $password): void
    {
        if (!Hash::needsRehash($user->getAuthPassword())) {
            return;
        }

        $this->connection->table($this->table)
            ->where('id', '=', $user->getAuthIdentifier())
            ->update(['password' => Hash::make($password)]);
    }

    /**
     * Store a new password. Log the user in again afterwards to keep the current
     * session; all others end.
     */
    public function updatePassword(Authenticatable $user, #[\SensitiveParameter] string $password): void
    {
        $values = ['password' => Hash::make($password), 'updated_at' => date('Y-m-d H:i:s')];

        // Whoever holds a leaked API token must lose it too.
        if ($this->connection->getSchemaBuilder()->hasColumn($this->table, 'api_token')) {
            $values['api_token'] = null;
        }

        $this->connection->table($this->table)
            ->where('id', '=', $user->getAuthIdentifier())
            ->update($values);

        (new ApiTokens($this->connection))->revokeAll($user->getAuthIdentifier());
    }

    public function retrieveByToken(string $token): ?Authenticatable
    {
        $hash = hash('sha256', $token);
        $row = $this->connection->table($this->table)->where('api_token', '=', $hash)->first();

        return $row !== null ? $this->hydrate($row) : null;
    }

    /**
     * Create a user row. Returns the hydrated user.
     *
     * @param array<string, mixed> $attributes
     */
    public function create(array $attributes): Authenticatable
    {
        if (isset($attributes['password']) && is_string($attributes['password'])) {
            $attributes['password'] = Hash::make($attributes['password']);
        }

        $attributes['created_at'] ??= date('Y-m-d H:i:s');
        $attributes['updated_at'] ??= date('Y-m-d H:i:s');

        $id = $this->connection->table($this->table)->insertGetId($attributes);

        $user = $this->retrieveById($id);

        if ($user === null) {
            throw new \RuntimeException('Failed to create user.');
        }

        return $user;
    }

    /**
     * Issue a new API token for the user. Returns the plain token (only shown once).
     */
    public function createToken(Authenticatable $user, string $name = 'default'): string
    {
        $plain = bin2hex(random_bytes(32));

        $this->connection->table($this->table)
            ->where('id', '=', $user->getAuthIdentifier())
            ->update(['api_token' => hash('sha256', $plain)]);

        return $plain;
    }

    /**
     * @param array<string, mixed> $row
     */
    protected function hydrate(array $row): Authenticatable
    {
        $class = $this->userClass;

        if (is_subclass_of($class, \Exora\Database\Orm\Model::class)) {
            $user = $class::newFromRow($row);

            if ($user instanceof Authenticatable) {
                return $user;
            }
        }

        return User::fromArray($row);
    }
}
