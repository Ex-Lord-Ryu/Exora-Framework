<?php

declare(strict_types=1);

namespace App\Models;

use Exora\Database\Orm\Model;

class Product extends Model
{
    protected string $table = 'products';

    /** @var list<string> */
    protected array $fillable = ['name', 'description', 'price', 'stock', 'active'];

    /** @var array<string, string> */
    protected array $casts = [
        'price' => 'float',
        'stock' => 'int',
        'active' => 'boolean',
    ];
}
