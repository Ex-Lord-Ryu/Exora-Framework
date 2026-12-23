<?php

declare(strict_types=1);

namespace App\Models;

use Exora\Auth\Authenticatable;
use Exora\Auth\AuthenticatableTrait;
use Exora\Database\Orm\Model;
use Exora\Database\Orm\ModelCollection;

/**
 * @property int $id
 * @property string $name
 * @property string $email
 * @property string $password
 * @property string|null $api_token
 * @property-read ModelCollection $products
 */
class User extends Model implements Authenticatable
{
    use AuthenticatableTrait;

    protected string $table = 'users';

    /** @var list<string> */
    protected array $fillable = ['name', 'email', 'password'];

    /** @var list<string> */
    protected array $hidden = ['password', 'remember_token', 'api_token'];

    public function products(): \Exora\Database\Orm\Relations\HasMany
    {
        return $this->hasMany(Product::class);
    }
}
