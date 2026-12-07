<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Причина отмены брони заведением. Храним код, а не текст: покупатель
 * видит подпись на своём языке. Свой текст — только у варианта Other.
 */
enum CancelReasonCode: string
{
    use HasOptions;

    case SoldOut = 'sold_out';
    case ClosingEarly = 'closing_early';
    case Other = 'other';

    public function label(): string
    {
        return match ($this) {
            self::SoldOut => __('Закончилось'),
            self::ClosingEarly => __('Закрываемся раньше'),
            self::Other => __('Другое'),
        };
    }
}
