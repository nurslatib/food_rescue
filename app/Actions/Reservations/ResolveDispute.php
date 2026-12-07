<?php

namespace App\Actions\Reservations;

use App\Enums\CancelledBy;
use App\Enums\CancelReasonCode;
use App\Enums\DisputeOutcome;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Разбор спора админом (правило 9). disputed_at, dispute_reason и no_show_at
 * не трогаем: это история, по ней строится витрина. Колонки событий
 * (picked_up_at, cancelled_at) получают время события, а не решения:
 * время решения хранится только в dispute_resolved_at.
 * Право разбирать (админ) проверяет ReservationPolicy::resolveDispute.
 */
class ResolveDispute
{
    /**
     * @throws ValidationException
     */
    public function handle(Reservation $reservation, DisputeOutcome $outcome, User $admin): Reservation
    {
        return DB::transaction(function () use ($reservation, $outcome, $admin) {
            // Блокируем бронь: два админа не должны разобрать один спор по-разному.
            // Заведение не блокируем — читаем только ставку комиссии, как и ConfirmPickup.
            $reservation = Reservation::with('offer.partner')->lockForUpdate()->findOrFail($reservation->id);

            if ($reservation->status !== ReservationStatus::Disputed) {
                throw ValidationException::withMessages([
                    'reservation' => __('Этот спор уже разобран.'),
                ]);
            }

            match ($outcome) {
                DisputeOutcome::PickedUp => $this->pickedUp($reservation),
                // no_show_at остаётся прежним: неявку отметил планировщик тогда.
                DisputeOutcome::NoShow => $reservation->status = ReservationStatus::NoShow,
                DisputeOutcome::NotGiven => $this->notGiven($reservation),
            };

            $reservation->dispute_resolved_at = now();
            $reservation->dispute_resolved_by = $admin->id;
            $reservation->save();

            return $reservation;
        }, attempts: 3);
    }

    /**
     * Точного времени выдачи никто не знает. Берём конец окна выдачи — последний
     * момент, когда выдача по правилам могла случиться: так событие остаётся
     * в своём дне для аналитики. А финансовый отчёт отнесёт комиссию к месяцу
     * разбора по dispute_resolved_at и не изменит уже закрытый месяц задним числом.
     */
    private function pickedUp(Reservation $reservation): void
    {
        $reservation->status = ReservationStatus::PickedUp;
        $reservation->picked_up_at = $reservation->offer->pickup_end;
        $reservation->commission_amount = ConfirmPickup::commission(
            $reservation->total_price,
            $reservation->offer->partner->commission_rate_bp,
        );
    }

    /**
     * Отмена «по вине заведения»: комиссии нет, количество в офер не возвращается
     * (окно давно закончилось). Время события — конец окна выдачи: к нему
     * заказ должны были выдать и не выдали.
     */
    private function notGiven(Reservation $reservation): void
    {
        $reservation->status = ReservationStatus::Cancelled;
        $reservation->cancelled_at = $reservation->offer->pickup_end;
        $reservation->cancelled_by = CancelledBy::Partner;
        $reservation->cancel_reason_code = CancelReasonCode::NotGiven;
        $reservation->cancel_reason = null;
    }
}
