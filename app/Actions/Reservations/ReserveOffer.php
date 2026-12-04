<?php

namespace App\Actions\Reservations;

use App\Enums\OfferKind;
use App\Enums\OfferStatus;
use App\Enums\ReservationStatus;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Бронирование (правило 4 из CLAUDE.md). Роль покупателя проверяет OfferPolicy,
 * а здесь — лимиты, блокировка покупателя и остаток.
 */
class ReserveOffer
{
    /**
     * @throws ValidationException
     */
    public function handle(User $user, Offer $offer, int $quantity): Reservation
    {
        $maxQuantity = config('foodrescue.reservation.max_quantity_per_reservation');

        if ($quantity < 1 || $quantity > $maxQuantity) {
            throw ValidationException::withMessages([
                'quantity' => __('В одной брони можно взять от 1 до :max шт.', ['max' => $maxQuantity]),
            ]);
        }

        return DB::transaction(function () use ($user, $offer, $quantity) {
            // Сначала блокируем строку покупателя: две одновременные брони
            // на разные оферы не должны вместе обойти лимит активных броней.
            $user = User::lockForUpdate()->findOrFail($user->id);

            $this->ensureBuyerCanReserve($user, $offer);

            // Затем строку офера: пока транзакция не закончилась, остаток
            // никто другой не прочитает и не изменит. Так два покупателя
            // не заберут один последний бокс.
            $offer = Offer::with('partner')->lockForUpdate()->findOrFail($offer->id);

            $this->ensureOfferAvailable($offer, $quantity);

            $reservation = new Reservation(['quantity' => $quantity]);
            $reservation->offer_id = $offer->id;
            $reservation->user_id = $user->id;
            $reservation->unit_price = $offer->price;
            $reservation->total_price = $offer->price * $quantity;
            $reservation->pickup_code = $this->generatePickupCode($offer);
            $reservation->status = ReservationStatus::Reserved;
            $reservation->reserved_at = now();
            $reservation->save();

            $offer->quantity_available -= $quantity;

            if ($offer->quantity_available === 0) {
                $offer->status = OfferStatus::SoldOut;
            }

            $offer->save();

            return $reservation;
        });
    }

    private function ensureBuyerCanReserve(User $user, Offer $offer): void
    {
        if ($user->isBlocked()) {
            throw ValidationException::withMessages([
                'reservation' => __('Бронирование недоступно до :date: слишком много неполученных заказов.', [
                    'date' => $user->blocked_until->translatedFormat('j F, H:i'),
                ]),
            ]);
        }

        $active = $user->reservations()->where('status', ReservationStatus::Reserved);
        $maxActive = config('foodrescue.reservation.max_active_reservations');

        if ((clone $active)->where('offer_id', $offer->id)->exists()) {
            throw ValidationException::withMessages([
                'reservation' => __('У вас уже есть бронь этого предложения.'),
            ]);
        }

        if ($active->count() >= $maxActive) {
            throw ValidationException::withMessages([
                'reservation' => __('Нельзя держать больше :max активных броней одновременно.', ['max' => $maxActive]),
            ]);
        }
    }

    private function ensureOfferAvailable(Offer $offer, int $quantity): void
    {
        $available = $offer->status === OfferStatus::Active
            && $offer->partner->isActive()
            && $offer->pickup_end->isFuture()
            // Товар с истёкшим сроком не продаём ни при каких условиях.
            && ($offer->kind !== OfferKind::Item || ! $offer->best_before->startOfDay()->lessThan(today()));

        if (! $available) {
            throw ValidationException::withMessages([
                'reservation' => __('Это предложение уже нельзя забронировать.'),
            ]);
        }

        if ($offer->quantity_available < $quantity) {
            throw ValidationException::withMessages([
                'quantity' => __('Осталось только :count шт.', ['count' => $offer->quantity_available]),
            ]);
        }
    }

    /**
     * 6 случайных цифр, уникальных в пределах офера. Строка офера заблокирована,
     * поэтому между проверкой и записью никто не займёт тот же код.
     */
    private function generatePickupCode(Offer $offer): string
    {
        $length = config('foodrescue.reservation.pickup_code_length');

        do {
            $code = str_pad((string) random_int(0, 10 ** $length - 1), $length, '0', STR_PAD_LEFT);
        } while ($offer->reservations()->where('pickup_code', $code)->exists());

        return $code;
    }
}
