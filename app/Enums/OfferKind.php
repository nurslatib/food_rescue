<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum OfferKind: string
{
    use HasOptions;

    case SurpriseBox = 'surprise_box';
    case Item = 'item';

    public function label(): string
    {
        return match ($this) {
            self::SurpriseBox => __('Сюрприз-бокс'),
            self::Item => __('Конкретный товар'),
        };
    }
}
