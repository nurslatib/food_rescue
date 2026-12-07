<?php

namespace App\Enums;

/**
 * Покупатели видят заведение и его оферы только в статусе Active.
 * Переходы (правило 11): pending → active | rejected; rejected → active; active ⇄ suspended.
 */
enum PartnerStatus: string
{
    case Pending = 'pending';
    case Active = 'active';
    case Rejected = 'rejected';
    case Suspended = 'suspended';

    public function label(): string
    {
        return match ($this) {
            self::Pending => __('На модерации'),
            self::Active => __('Активно'),
            self::Rejected => __('Отклонено'),
            self::Suspended => __('Приостановлено'),
        };
    }

    public function color(): string
    {
        return match ($this) {
            self::Pending => 'amber',
            self::Active => 'green',
            self::Rejected => 'zinc',
            self::Suspended => 'red',
        };
    }
}
