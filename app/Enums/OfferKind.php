<?php

namespace App\Enums;

enum OfferKind: string
{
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
