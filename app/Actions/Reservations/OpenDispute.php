<?php

namespace App\Actions\Reservations;

use App\Enums\DisputeReason;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Спор по no-show (правило 9): в течение dispute.window_hours после отметки
 * покупатель говорит, что забрал заказ или что заведение его не выдало.
 * Комиссия не начисляется; разбирает админ (этап 5). no_show_at остаётся
 * как история. Право спорить (своя бронь) проверяет ReservationPolicy.
 */
class OpenDispute
{
    /**
     * @throws ValidationException
     */
    public function handle(Reservation $reservation, DisputeReason $reason): Reservation
    {
        return DB::transaction(function () use ($reservation, $reason) {
            // Блокируем строку: спор и, например, повторный клик не должны записаться дважды.
            $reservation = Reservation::lockForUpdate()->findOrFail($reservation->id);

            if (! $reservation->canDispute()) {
                throw ValidationException::withMessages([
                    'reservation' => __('Открыть спор по этой брони уже нельзя.'),
                ]);
            }

            $reservation->status = ReservationStatus::Disputed;
            $reservation->disputed_at = now();
            $reservation->dispute_reason = $reason;
            $reservation->save();

            return $reservation;
        }, attempts: 3);
    }
}
