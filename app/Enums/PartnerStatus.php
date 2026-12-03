<?php

namespace App\Enums;

/**
 * Покупатели видят заведение и его оферы только в статусе Active.
 */
enum PartnerStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('На модерации'),
            self::Active => __('Активно'),
            self::Suspended => __('Приостановлено'),
        };
    }
}
