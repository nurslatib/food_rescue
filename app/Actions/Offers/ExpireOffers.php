<?php

namespace App\Actions\Offers;

use App\Enums\OfferStatus;
use App\Models\Offer;

/**
 * Планировщик (правило 8): офер active с прошедшим pickup_end → expired.
 * Офер sold_out остаётся sold_out: для метрик это финальное состояние
 * «всё разобрали». Остановленный (cancelled) тоже не трогаем.
 *
 * Один UPDATE: строки блокируются только на время оператора, а условие
 * status = active в WHERE не даст перезаписать офер, который за это время
 * успели распродать или остановить.
 */
class ExpireOffers
{
    /**
     * @return int сколько оферов переведено в expired
     */
    public function handle(): int
    {
        return Offer::query()
            ->where('status', OfferStatus::Active)
            ->where('pickup_end', '<=', now())
            ->update(['status' => OfferStatus::Expired]);
    }
}
