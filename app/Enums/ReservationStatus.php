<?php

namespace App\Enums;

enum ReservationStatus: string
{
    case Reserved = 'reserved';
    case PickedUp = 'picked_up';
    case Cancelled = 'cancelled';
    case NoShow = 'no_show';

    // Покупатель оспорил no-show; разбирает админ (этап 5).
    case Disputed = 'disputed';

    public function label(): string
    {
        return match ($this) {
            self::Reserved => __('Забронировано'),
            self::PickedUp => __('Получено'),
            self::Cancelled => __('Отменено'),
            self::NoShow => __('Не пришёл'),
            self::Disputed => __('Спор'),
        };
    }

    /**
     * Цвет бейджа Flux.
     */
    public function color(): string
    {
        return match ($this) {
            self::Reserved => 'blue',
            self::PickedUp => 'green',
            self::Cancelled => 'zinc',
            self::NoShow => 'red',
            self::Disputed => 'amber',
        };
    }
}
