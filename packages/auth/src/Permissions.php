<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Database\Connection;
use Exora\Database\Orm\Model;

/**
 * Which role may do what, kept in the database.
 *
 *   php exora role:grant cashier sales.create sales.view
 *   php exora role:assign kasir@example.com cashier
 *
 * The names then work wherever an ability does: can('sales.create'), @can,
 * Gate::authorize(), and the "can:sales.create" middleware. An account has one
 * role (users.role); "admin" holds every permission.
 */
class Permissions
{
    public const ADMIN = 'admin';

    /** @var array<string, list<string>> */
    private array $cache = [];

    private ?bool $ready = null;

    public function __construct(
        private readonly Connection $connection,
        private readonly string $table = 'role_permissions',
    ) {
    }

    public function grant(string $role, string ...$permissions): void
    {
        $role = $this->name($role);

        foreach ($permissions as $permission) {
            $this->connection->table($this->table)->upsert(
                [['role' => $role, 'permission' => $this->name($permission)]],
                ['role', 'permission'],
                [],
            );
        }

        unset($this->cache[$role]);
    }

    public function revoke(string $role, string ...$permissions): void
    {
        $role = $this->name($role);

        if ($permissions !== []) {
            $this->connection->table($this->table)->where('role', '=', $role)
                ->whereIn('permission', array_values($permissions))->delete();
        }

        unset($this->cache[$role]);
    }

    /**
     * @return list<string> the permissions of a role
     */
    public function of(string $role): array
    {
        if (!$this->ready()) {
            return [];
        }

        return $this->cache[$role] ??= array_map('strval', array_column(
            $this->connection->table($this->table)->where('role', '=', $role)->orderBy('permission')->get(),
            'permission',
        ));
    }

    /**
     * @return list<string> the roles that can be given to an account
     */
    public function roles(): array
    {
        $stored = $this->ready()
            ? array_map('strval', array_column($this->connection->table($this->table)->select('role')->distinct()->orderBy('role')->get(), 'role'))
            : [];

        return array_values(array_unique(['user', self::ADMIN, ...$stored]));
    }

    public function allows(?Authenticatable $user, string $permission): bool
    {
        if (!$user instanceof Model || !$this->ready()) {
            return false;
        }

        $role = (string) $user->getAttribute('role');

        return $role === self::ADMIN || ($role !== '' && in_array($permission, $this->of($role), true));
    }

    private function ready(): bool
    {
        return $this->ready ??= $this->connection->getSchemaBuilder()->hasTable($this->table);
    }

    private function name(string $name): string
    {
        if (preg_match('/^[A-Za-z0-9_.:-]{1,100}$/', $name) !== 1) {
            throw new \InvalidArgumentException("[{$name}] is not a usable role or permission name.");
        }

        return $name;
    }
}
