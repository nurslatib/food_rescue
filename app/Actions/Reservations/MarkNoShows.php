<?php

namespace App\Actions\Reservations;

use App\Enums\ReservationStatus;
use App\Models\Reservation;

/**
 * Планировщик (правило 8): бронь, которая после pickup_end + no_show_grace_minutes
 * всё ещё reserved, → no_show с временем отметки no_show_at.
 *
 * Один UPDATE. Гонку с ConfirmPickup решает условие status = reserved в WHERE:
 * если сотрудник в этот момент выдаёт бронь, PostgreSQL дождётся конца его
 * транзакции и перепроверит условие — выданная бронь в no_show не попадёт.
 * Пользователя не трогаем: автоматической блокировки нет (правило 8).
 */
class MarkNoShows
{
    /**
     * @return int сколько броней отмечено no_show
     */
    public function handle(): int
    {
        $deadline = now()->subMinutes(config('foodrescue.reservation.no_show_grace_minutes'));

        // Условие — ровно отрицание скоупа Reservation::active() для статуса reserved.
        return Reservation::query()
            ->where('status', ReservationStatus::Reserved)
            ->whereHas('offer', fn ($offer) => $offer->where('pickup_end', '<=', $deadline))
            ->update([
                'status' => ReservationStatus::NoShow,
                'no_show_at' => now(),
            ]);
    }
}
