<?php

namespace App\Enums;

enum OfferStatus: string
{
    case Active = 'active';
    case SoldOut = 'sold_out';
    case Expired = 'expired';
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('В продаже'),
            self::SoldOut => __('Распродано'),
            self::Expired => __('Время вышло'),
            self::Cancelled => __('Отменено'),
        };
    }
}
