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

    /**
     * Цвет типа: имя цвета Flux/Tailwind для бейджей и фильтров. Те же цвета
     * (оттенок 600) — фон картинок по умолчанию в public/images/defaults.
     */
    public function color(): string
    {
        return match ($this) {
            self::Bakery => 'amber',
            self::Coffee => 'orange',
            self::Confectionery => 'pink',
            self::Cafe => 'emerald',
            self::Restaurant => 'indigo',
            self::Grocery => 'lime',
        };
    }

    /**
     * Картинка по умолчанию: цветной фон и иконка типа. Ей показываются
     * сюрприз-боксы и товары без фото.
     */
    public function defaultImageUrl(): string
    {
        return asset("images/defaults/{$this->value}.svg");
    }
}
