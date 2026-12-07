<?php

namespace App\Enums;

/**
 * Что покупатель говорит в споре после no-show (правило 9).
 */
enum DisputeReason: string
{
    // «Я забрал заказ»: заведение выдало, но не ввело код.
    case PickedUp = 'picked_up';

    // «Заведение не выдало заказ».
    case NotGiven = 'not_given';

    public function label(): string
    {
        return match ($this) {
            self::PickedUp => __('Я забрал заказ'),
            self::NotGiven => __('Заведение не выдало заказ'),
        };
    }
}
