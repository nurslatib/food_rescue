<?php

namespace App\Actions\Offers;

use App\Enums\OfferStatus;
use App\Models\Offer;
use Illuminate\Validation\ValidationException;

/**
 * «Остановить продажу» (правило 6). Новые брони становятся невозможны, а уже
 * сделанные остаются в силе: покупатели о них знают и придут. Отменить
 * конкретную бронь заведение может отдельно, с причиной (CancelReservationByPartner).
 * Статус офера — cancelled: в базе это значение не меняли, меняется только подпись.
 */
class StopOfferSales
{
    /**
     * @throws ValidationException
     */
    public function handle(Offer $offer): Offer
    {
        if (! $offer->canStopSales()) {
            throw ValidationException::withMessages([
                'offer' => __('Продажу этого предложения уже нельзя остановить.'),
            ]);
        }

        $offer->status = OfferStatus::Cancelled;
        $offer->cancelled_at = now();
        $offer->save();

        return $offer;
    }
}
