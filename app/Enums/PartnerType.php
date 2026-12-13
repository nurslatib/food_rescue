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
     * Во множественном числе — для чипов фильтра в ленте: «Пекарни», «Кафе».
     */
    public function pluralLabel(): string
    {
        return match ($this) {
            self::Bakery => __('Пекарни'),
            self::Coffee => __('Кофейни'),
            self::Confectionery => __('Кондитерские'),
            self::Cafe => __('Кафе'),
            self::Restaurant => __('Рестораны'),
            self::Grocery => __('Магазины'),
        };
    }

    /**
     * Цвета картинки по умолчанию: bg — фон блока под SVG, fg — цвет линий иконки
     * (он же записан в public/images/defaults/{type}.svg, это проверяет тест).
     * Одно место для обоих цветов: шаблоны их не хардкодят.
     *
     * @return array{bg: string, fg: string}
     */
    public function defaultImageColors(): array
    {
        return match ($this) {
            self::Bakery => ['bg' => '#3A2A17', 'fg' => '#F2C27B'],
            self::Coffee => ['bg' => '#33261E', 'fg' => '#D9B59A'],
            self::Confectionery => ['bg' => '#3A2029', 'fg' => '#F0A3BF'],
            self::Cafe => ['bg' => '#1B3327', 'fg' => '#8FD6B0'],
            self::Restaurant => ['bg' => '#1F2638', 'fg' => '#A9BCE8'],
            self::Grocery => ['bg' => '#2A3018', 'fg' => '#C9D67F'],
        };
    }

    /**
     * Картинка по умолчанию: иконка типа на прозрачном фоне. Ей показываются
     * сюрприз-боксы и товары без фото; фон блока — defaultImageColors()['bg'].
     */
    public function defaultImageUrl(): string
    {
        return asset("images/defaults/{$this->value}.svg");
    }

    /** Фото сюрприз-бокса для типа заведения: public/images/boxes/{type}.webp (1376×768). */
    public function boxImageUrl(): string
    {
        return asset("images/boxes/{$this->value}.webp");
    }
}
