<?php

namespace App\Enums;

use App\Models\User;

/**
 * Почему этот офер нельзя забронировать прямо сейчас. Причину находит
 * ReserveOffer::blockReason() — теми же проверками, что и handle(),
 * поэтому страница предложения и бронирование не расходятся.
 */
enum ReserveBlockReason
{
    case Guest;
    case NotBuyer;
    case OwnPartner;
    case Blocked;
    case AlreadyReserved;
    case ActiveLimit;
    case SoldOut;
    case SalesStopped;
    case WindowEnded;

    /**
     * Текст для покупателя. Для Blocked нужен пользователь: в тексте дата и контакт.
     */
    public function message(?User $user = null): string
    {
        return match ($this) {
            self::Guest => __('Войдите, чтобы забронировать'),
            self::NotBuyer => __('Бронировать могут только покупатели.'),
            self::OwnPartner => __('Это предложение вашего заведения.'),
            self::Blocked => $user?->blockedNotice() ?? '',
            self::AlreadyReserved => __('У вас уже есть бронь этого предложения.'),
            self::ActiveLimit => __('Нельзя держать больше :max активных броней одновременно.', ['max' => config('foodrescue.reservation.max_active_reservations')]),
            self::SoldOut => __('Распродано'),
            self::SalesStopped => __('Продажа остановлена.'),
            self::WindowEnded => __('Окно выдачи закончилось.'),
        };
    }
}
