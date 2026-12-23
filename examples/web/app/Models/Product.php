<?php

declare(strict_types=1);

namespace App\Models;

use Exora\Database\Orm\Model;

/**
 * @property int $id
 * @property int $user_id
 * @property string $name
 * @property float $price
 * @property string|null $description
 * @property-read User|null $user
 */
class Product extends Model
{
    protected string $table = 'products';

    /** @var list<string> */
    protected array $fillable = ['user_id', 'name', 'price', 'description'];

    /** @var array<string, string> */
    protected array $casts = [
        'user_id' => 'int',
        'price' => 'float',
    ];

    public function user(): \Exora\Database\Orm\Relations\BelongsTo
    {
        return $this->belongsTo(User::class);
    }
}
