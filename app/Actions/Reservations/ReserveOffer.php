<?php

namespace App\Actions\Reservations;

use App\Enums\OfferStatus;
use App\Enums\ReservationStatus;
use App\Enums\ReserveBlockReason;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Gate;
use Illuminate\Validation\ValidationException;

/**
 * Бронирование (правило 5 из CLAUDE.md). Роль покупателя проверяет OfferPolicy,
 * а здесь — лимиты, блокировка покупателя и остаток.
 * blockReason() — те же проверки без блокировок строк: по ним страница
 * предложения заранее показывает, почему кнопка неактивна.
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

        // attempts: 3 — при взаимной блокировке PostgreSQL обрывает одну из транзакций;
        // она выполнится заново с чистого состояния: модели внутри загружаются из базы.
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
        }, attempts: 3);
    }

    /**
     * Почему пользователь не может забронировать офер прямо сейчас; null — может.
     * Без блокировок строк, только для показа: окончательно решает handle().
     * Нужна загруженная связь offer.partner.
     */
    public function blockReason(?User $user, Offer $offer): ?ReserveBlockReason
    {
        // Сначала — сам офер: если он распродан или окно прошло, это важно всем,
        // и гостю незачем предлагать войти. handle() проверяет в своём порядке,
        // но набор проверок тот же.
        $offerReason = $this->offerBlockReason($offer);

        if ($offerReason !== null) {
            return $offerReason;
        }

        if ($user === null) {
            return ReserveBlockReason::Guest;
        }

        // Роль и «своё заведение» решает OfferPolicy::reserve — здесь только называем причину.
        if (Gate::forUser($user)->denies('reserve', $offer)) {
            return $user->partner_id !== null && $user->partner_id === $offer->partner_id
                ? ReserveBlockReason::OwnPartner
                : ReserveBlockReason::NotBuyer;
        }

        return $this->buyerBlockReason($user, $offer);
    }

    private function ensureBuyerCanReserve(User $user, Offer $offer): void
    {
        $reason = $this->buyerBlockReason($user, $offer);

        if ($reason !== null) {
            throw ValidationException::withMessages([
                'reservation' => $reason->message($user),
            ]);
        }
    }

    private function buyerBlockReason(User $user, Offer $offer): ?ReserveBlockReason
    {
        if ($user->isBlocked()) {
            return ReserveBlockReason::Blocked;
        }

        $active = $user->reservations()->active();

        if ((clone $active)->where('offer_id', $offer->id)->exists()) {
            return ReserveBlockReason::AlreadyReserved;
        }

        if ($active->count() >= config('foodrescue.reservation.max_active_reservations')) {
            return ReserveBlockReason::ActiveLimit;
        }

        return null;
    }

    /**
     * Правило то же, что Offer::isReservable(), — здесь ещё и с причиной для покупателя.
     */
    private function offerBlockReason(Offer $offer): ?ReserveBlockReason
    {
        return match (true) {
            $offer->isReservable() => null,
            $offer->status === OfferStatus::SoldOut, $offer->quantity_available <= 0 => ReserveBlockReason::SoldOut,
            $offer->status === OfferStatus::Cancelled => ReserveBlockReason::SalesStopped,
            default => ReserveBlockReason::WindowEnded,
        };
    }

    private function ensureOfferAvailable(Offer $offer, int $quantity): void
    {
        // Текст общий для всех причин — так было и до blockReason(); подробную причину
        // покупатель видит на странице предложения ещё до нажатия.
        if ($this->offerBlockReason($offer) !== null) {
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
