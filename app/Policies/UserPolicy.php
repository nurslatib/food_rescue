<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\User;

/**
 * Управление пользователями в админке. Других админов админ не трогает:
 * их не блокируют и им не сбрасывают пароль.
 */
class UserPolicy
{
    public function viewAny(User $user): bool
    {
        return $user->hasRole(UserRole::Admin);
    }

    public function block(User $user, User $target): bool
    {
        return $this->managesNonAdmin($user, $target);
    }

    public function unblock(User $user, User $target): bool
    {
        return $this->managesNonAdmin($user, $target);
    }

    public function resetPassword(User $user, User $target): bool
    {
        return $this->managesNonAdmin($user, $target);
    }

    private function managesNonAdmin(User $user, User $target): bool
    {
        return $user->hasRole(UserRole::Admin) && ! $target->hasRole(UserRole::Admin);
    }
}
