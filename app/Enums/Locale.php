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

    /**
     * Короткая подпись для переключателя в шапке покупателя: RU, KY.
     */
    public function shortLabel(): string
    {
        return strtoupper($this->value);
    }
}
