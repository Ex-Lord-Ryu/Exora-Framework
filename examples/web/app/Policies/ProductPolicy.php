<?php

declare(strict_types=1);

namespace App\Policies;

use App\Models\Product;
use Exora\Auth\Authenticatable;

class ProductPolicy
{
    public function update(?Authenticatable $user, Product $product): bool
    {
        return $user !== null && $user->getAuthIdentifier() === $product->user_id;
    }

    public function delete(?Authenticatable $user, Product $product): bool
    {
        return $this->update($user, $product);
    }
}
