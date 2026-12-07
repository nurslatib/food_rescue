<?php

namespace App\Actions\Reservations;

use App\Enums\CancelledBy;
use App\Enums\OfferStatus;
use App\Enums\ReservationStatus;
use App\Models\Offer;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Отмена брони покупателем (правило 6). Количество возвращается в офер:
 * при отмене покупателем бокс снова можно продать.
 * Что бронь своя, проверяет ReservationPolicy.
 */
class CancelReservation
{
    /**
     * @throws ValidationException
     */
    public function handle(Reservation $reservation): Reservation
    {
        // attempts: 3 — при взаимной блокировке PostgreSQL обрывает одну из транзакций;
        // она выполнится заново с чистого состояния: модели внутри загружаются из базы.
        return DB::transaction(function () use ($reservation) {
            // Блокируем офер, как и при бронировании: остаток меняется только под блокировкой.
            $offer = Offer::lockForUpdate()->findOrFail($reservation->offer_id);
            $reservation = Reservation::lockForUpdate()->findOrFail($reservation->id);
            $reservation->setRelation('offer', $offer);

            if (! $reservation->isCancellable()) {
                throw ValidationException::withMessages([
                    'reservation' => __('Эту бронь уже нельзя отменить.'),
                ]);
            }

            $reservation->status = ReservationStatus::Cancelled;
            $reservation->cancelled_at = now();
            $reservation->cancelled_by = CancelledBy::Buyer;
            $reservation->save();

            $offer->quantity_available += $reservation->quantity;

            // Распроданный офер снова в продаже. Снятый партнёром — нет:
            // партнёр сам решил его не продавать.
            if ($offer->status === OfferStatus::SoldOut) {
                $offer->status = OfferStatus::Active;
            }

            $offer->save();

            return $reservation;
        }, attempts: 3);
    }
}
