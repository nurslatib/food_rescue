<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

enum PartnerType: string
{
    use HasOptions;

    case Bakery = 'bakery';
    case Coffee = 'coffee';
    case Confectionery = 'confectionery';
    case Cafe = 'cafe';
    case Restaurant = 'restaurant';
    case Grocery = 'grocery';

    public function label(): string
    {
        return match ($this) {
            self::Bakery => __('Пекарня'),
            self::Coffee => __('Кофейня'),
            self::Confectionery => __('Кондитерская'),
            self::Cafe => __('Кафе'),
            self::Restaurant => __('Ресторан'),
            self::Grocery => __('Магазин'),
        };
    }
}
