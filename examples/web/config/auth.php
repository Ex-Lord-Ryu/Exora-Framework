<?php

declare(strict_types=1);

use App\Models\Product;
use App\Policies\ProductPolicy;

return [
    'default' => 'session',
    'table' => 'users',
    'home' => '/products',
    'policies' => [
        Product::class => ProductPolicy::class,
    ],
];
