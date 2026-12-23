<?php

declare(strict_types=1);

use App\Models\Product;
use App\Policies\ProductPolicy;

return [
    'default' => 'session',
    'table' => 'users',
    'policies' => [
        Product::class => ProductPolicy::class,
    ],
];
