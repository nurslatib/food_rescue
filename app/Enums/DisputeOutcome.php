<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Решение админа по спору (правило 9).
 */
enum DisputeOutcome: string
{
    use HasOptions;

    // Заказ выдан, код не ввели: бронь picked_up, комиссия начисляется.
    case PickedUp = 'picked_up';

    // Покупатель не пришёл: бронь возвращается в no_show.
    case NoShow = 'no_show';

    // Заведение не выдало заказ: бронь cancelled, cancelled_by = partner, причина not_given.
    case NotGiven = 'not_given';

    public function label(): string
    {
        return match ($this) {
            self::PickedUp => __('Выдано — начислить комиссию'),
            self::NoShow => __('Не получено — покупатель не пришёл'),
            self::NotGiven => __('Заведение не выдало заказ'),
        };
    }
}
