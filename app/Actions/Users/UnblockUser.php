<?php

namespace App\Actions\Users;

use App\Models\User;

/**
 * Снятие блокировки. blocked_at и blocked_by остаются: это история
 * последней блокировки.
 */
class UnblockUser
{
    public function handle(User $user): User
    {
        $user->blocked_until = null;
        $user->save();

        return $user;
    }
}
