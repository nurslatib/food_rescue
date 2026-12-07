<?php

namespace App\Enums;

use App\Enums\Concerns\HasOptions;

/**
 * Причина отмены брони заведением. Храним код, а не текст: покупатель
 * видит подпись на своём языке. Свой текст — только у варианта Other.
 * NotGiven ставит только админ, когда по спору выяснилось, что заведение
 * не выдало заказ (правило 9); заведение выбрать его не может.
 */
enum CancelReasonCode: string
{
    use HasOptions;

    case SoldOut = 'sold_out';
    case ClosingEarly = 'closing_early';
    case Other = 'other';
    case NotGiven = 'not_given';

    public function label(): string
    {
        return match ($this) {
            self::SoldOut => __('Закончилось'),
            self::ClosingEarly => __('Закрываемся раньше'),
            self::Other => __('Другое'),
            self::NotGiven => __('Заказ не выдан'),
        };
    }

    /**
     * Причины, которые может выбрать заведение.
     *
     * @return list<self>
     */
    public static function forPartner(): array
    {
        return [self::SoldOut, self::ClosingEarly, self::Other];
    }

    /**
     * @return array<string, string>
     */
    public static function partnerOptions(): array
    {
        return collect(self::forPartner())->mapWithKeys(fn (self $case) => [$case->value => $case->label()])->all();
    }
}
