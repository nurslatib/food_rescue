<?php

namespace App\Actions\Users;

use App\Enums\UserRole;
use App\Models\User;
use Illuminate\Validation\ValidationException;

/**
 * Ручная блокировка бронирования на no_show.block_days дней (правило 8:
 * автоматической блокировки нет, решает админ). Уже сделанные брони остаются.
 * Право блокировать проверяет UserPolicy::block.
 */
class BlockUser
{
    /**
     * @throws ValidationException
     */
    public function handle(User $user, User $admin): User
    {
        // Дублирует политику: правило действует при любом вызове, не только с экрана.
        if ($user->hasRole(UserRole::Admin)) {
            throw ValidationException::withMessages([
                'user' => __('Администратора заблокировать нельзя.'),
            ]);
        }

        $user->blocked_until = now()->addDays(config('foodrescue.no_show.block_days'));
        $user->blocked_at = now();
        $user->blocked_by = $admin->id;
        $user->save();

        return $user;
    }
}
