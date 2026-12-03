<?php

namespace App\Actions\Offers;

use App\Enums\OfferStatus;
use App\Models\Offer;
use Illuminate\Validation\ValidationException;

/**
 * Снять офер с продажи. Новые брони становятся невозможны, а уже
 * сделанные остаются в силе: покупатели о них знают и придут,
 * уведомить их об отмене в MVP нечем.
 */
class CancelOffer
{
    /**
     * @throws ValidationException
     */
    public function handle(Offer $offer): Offer
    {
        if (! $offer->isCancellable()) {
            throw ValidationException::withMessages([
                'offer' => __('Это предложение уже нельзя снять с продажи.'),
            ]);
        }

        $offer->status = OfferStatus::Cancelled;
        $offer->cancelled_at = now();
        $offer->save();

        return $offer;
    }
}
