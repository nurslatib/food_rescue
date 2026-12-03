<?php

namespace App\Enums;

/**
 * Язык интерфейса. Значение совпадает с именем папки в lang/.
 */
enum Locale: string
{
    case Ru = 'ru';
    case Ky = 'ky';

    public function label(): string
    {
        return match ($this) {
            self::Ru => __('Русский'),
            self::Ky => __('Кыргызча'),
        };
    }
}
