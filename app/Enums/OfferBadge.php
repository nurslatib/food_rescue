<?php

namespace App\Enums;

use App\Models\Offer;
use Carbon\CarbonInterface;

/**
 * Бейдж поверх картинки в карточке ленты. Бейдж всегда один — по приоритету:
 * «Осталось N» важнее «Можно забрать сейчас»: срочность покупателю нужнее.
 */
enum OfferBadge
{
    case LowStock;
    case PickupNow;

    public static function for(Offer $offer, CarbonInterface $now): ?self
    {
        if ($offer->quantity_available > 0 && $offer->quantity_available <= config('foodrescue.low_stock_threshold')) {
            return self::LowStock;
        }

        if ($offer->isPickupNow($now)) {
            return self::PickupNow;
        }

        return null;
    }

    public function label(Offer $offer): string
    {
        return match ($this) {
            self::LowStock => __('Осталось :count', ['count' => $offer->quantity_available]),
            self::PickupNow => __('Можно забрать сейчас'),
        };
    }

    /**
     * Цвет бейджа: urgent — только для срочного, brand-soft — для «можно сейчас».
     */
    public function classes(): string
    {
        return match ($this) {
            self::LowStock => 'bg-fr-urgent-bg text-fr-urgent-ink',
            self::PickupNow => 'bg-fr-brand-soft text-fr-brand-soft-ink',
        };
    }
}
