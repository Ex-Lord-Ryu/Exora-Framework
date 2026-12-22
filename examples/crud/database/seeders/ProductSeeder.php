<?php

declare(strict_types=1);

namespace Database\Seeders;

use App\Models\Product;
use Exora\Database\Seeder;

class ProductSeeder extends Seeder
{
    public function run(): void
    {
        foreach ([
            ['name' => 'Keyboard', 'description' => 'Mechanical keyboard', 'price' => 59.9, 'stock' => 12],
            ['name' => 'Mouse', 'description' => 'Wireless mouse', 'price' => 25.5, 'stock' => 30],
            ['name' => 'Monitor', 'description' => '27 inch monitor', 'price' => 219.0, 'stock' => 5],
        ] as $row) {
            Product::create($row);
        }
    }
}
