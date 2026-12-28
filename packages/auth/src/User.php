<?php

declare(strict_types=1);

namespace Exora\Auth;

use Exora\Database\Orm\Model;

/**
 * Built-in user model usable directly with the database provider. Extend it
 * (or use your own Model with AuthenticatableTrait) to add relations/casts.
 *
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string|null $remember_token
 * @property string|null $api_token
 *
 */
class User extends Model implements Authenticatable
{
    use AuthenticatableTrait;

    protected string $table = 'users';

    /** @var list<string> */
    protected array $fillable = ['name', 'email', 'password'];

    /** @var list<string> */
    protected array $hidden = ['password', 'api_token', 'remember_token'];

    /** @var array<string, string> */
    protected array $casts = [
        'id' => 'int',
    ];

    /**
     * Build a user from a plain array (used when the provider is given a
     * non-Model user class).
     *
     * @param array<string, mixed> $row
     */
    public static function fromArray(array $row): self
    {
        $user = new self();
        $user->attributes = $row;
        $user->original = $row;
        $user->exists = true;

        return $user;
    }
}
