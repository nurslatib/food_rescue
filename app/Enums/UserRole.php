<?php

namespace App\Enums;

/**
 * Роль пользователя. Сотрудник заведения связан с ним через users.partner_id.
 */
enum UserRole: string
{
    case Buyer = 'buyer';
    case Partner = 'partner';
    case Admin = 'admin';

    public function label(): string
    {
        return match ($this) {
            self::Buyer => __('Покупатель'),
            self::Partner => __('Партнёр'),
            self::Admin => __('Администратор'),
        };
    }
}
