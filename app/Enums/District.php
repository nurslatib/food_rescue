<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Районы Бишкека.
 */
enum District: string
{
    use HasOptions;

    case Leninsky = 'leninsky';
    case Oktyabrsky = 'oktyabrsky';
    case Pervomaysky = 'pervomaysky';
    case Sverdlovsky = 'sverdlovsky';

    public function label(): string
    {
        return match ($this) {
            self::Leninsky => __('Ленинский район'),
            self::Oktyabrsky => __('Октябрьский район'),
            self::Pervomaysky => __('Первомайский район'),
            self::Sverdlovsky => __('Свердловский район'),
        };
    }
}
