<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Product;
use App\Models\User;

/**
 * Каталог ведут сотрудники заведения, и только своего. Каталог можно заполнять
 * и до одобрения заявки: публиковать оферы всё равно не даст OfferPolicy::create.
 * Удаления нет вовсе: товары только архивируются.
 */
class ProductPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::Partner) && $user->partner_id !== null;
    }

    public function create(User $user): bool
    {
        return $this->viewAny($user);
    }

    public function update(User $user, Product $product): bool
    {
        return $user->hasRole(UserRole::Partner) && $user->partner_id === $product->partner_id;
    }

    public function archive(User $user, Product $product): bool
    {
        return $this->update($user, $product);
    }

    public function restore(User $user, Product $product): bool
    {
        return $this->update($user, $product);
    }
}
