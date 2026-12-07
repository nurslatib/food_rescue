<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Выдача заказа: заведение вводит код покупателя, бронь становится picked_up
 * и с неё считается комиссия. Право сотрудника на эту бронь проверяет
 * ReservationPolicy до вызова.
 */
class ConfirmPickup
{
    /**
     * @throws ValidationException
     */
    public function handle(Reservation $reservation, string $code): Reservation
    {
        // attempts: 3 — при взаимной блокировке PostgreSQL обрывает одну из транзакций;
        // она выполнится заново с чистого состояния: модели внутри загружаются из базы.
        return DB::transaction(function () use ($reservation, $code) {
            // Блокируем строку: два сотрудника не должны выдать одну бронь дважды.
            $reservation = Reservation::with('offer.partner')
                ->lockForUpdate()
                ->findOrFail($reservation->id);

            // Сравнение строк за постоянное время, чтобы по времени ответа нельзя было подбирать код.
            if (! hash_equals($reservation->pickup_code, $code)) {
                throw ValidationException::withMessages([
                    'code' => __('Бронь с таким кодом не найдена.'),
                ]);
            }

            if ($reservation->status !== ReservationStatus::Reserved) {
                throw ValidationException::withMessages([
                    'code' => __('Эта бронь уже не активна: :status.', ['status' => $reservation->status->label()]),
                ]);
            }

            // Правило 7: выдать можно только активную бронь. Позже — только через спор и админа.
            if (! $reservation->isActive()) {
                throw ValidationException::withMessages([
                    'code' => __('Срок выдачи этой брони истёк. Если заказ выдан, покупатель может открыть спор.'),
                ]);
            }

            $reservation->status = ReservationStatus::PickedUp;
            $reservation->picked_up_at = now();
            $reservation->commission_amount = self::commission(
                $reservation->total_price,
                $reservation->offer->partner->commission_rate_bp,
            );
            $reservation->save();

            return $reservation;
        }, attempts: 3);
    }

    /**
     * max(round(total * bp / 10000), min_commission) в целых числах.
     * + 5000 перед делением на 10000 — это округление до ближайшего тыйына
     * (половина вверх) без float.
     */
    public static function commission(int $totalPrice, int $rateBp): int
    {
        $commission = intdiv($totalPrice * $rateBp + 5000, 10000);

        return max($commission, config('foodrescue.commission.min_commission'));
    }
}
