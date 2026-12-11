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
            // Не «Не пришёл»: при оплате на месте no_show может значить и то,
            // что заведение не ввело код. Подпись не должна обвинять покупателя.
            self::NoShow => __('Не получено'),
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

    /**
     * Цвет бейджа статуса на экранах покупателя (тема fr-). Красный — только «не получено».
     */
    public function buyerBadgeClasses(): string
    {
        return match ($this) {
            self::Reserved, self::PickedUp => 'bg-fr-brand-soft text-fr-brand-soft-ink',
            self::Cancelled => 'bg-fr-neutral-bg text-fr-ink-2',
            self::NoShow => 'bg-fr-urgent-bg text-fr-urgent-ink',
            self::Disputed => 'bg-fr-warning-bg text-fr-warning-ink',
        };
    }
}
