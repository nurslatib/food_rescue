<?php

namespace App\Enums;

enum OfferStatus: string
{
    case Active = 'active';
    case SoldOut = 'sold_out';
    case Expired = 'expired';
    // Продажа остановлена, существующие брони в силе (StopOfferSales).
    case Cancelled = 'cancelled';

    public function label(): string
    {
        return match ($this) {
            self::Active => __('В продаже'),
            self::SoldOut => __('Распродано'),
            self::Expired => __('Время вышло'),
            self::Cancelled => __('Продажа остановлена'),
        };
    }

    /**
     * Цвет бейджа Flux.
     */
    public function color(): string
    {
        return match ($this) {
            self::Active => 'green',
            self::SoldOut => 'amber',
            self::Expired => 'zinc',
            self::Cancelled => 'red',
        };
    }
}
