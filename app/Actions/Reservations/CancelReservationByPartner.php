<?php

namespace App\Actions\Reservations;

use App\Enums\CancelledBy;
use App\Enums\CancelReasonCode;
use App\Enums\ReservationStatus;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Отмена брони заведением (правило 6). Причина обязательна, покупателю
 * отмена ничем не грозит. Количество в офер НЕ возвращается: обычно причина —
 * «закончилось», и бокс не должен снова появиться в ленте. Поэтому офер
 * не блокируем и не меняем — блокируем только бронь.
 * Право отменять (сотрудник этого заведения) проверяет ReservationPolicy.
 */
class CancelReservationByPartner
{
    /**
     * @throws ValidationException
     */
    public function handle(Reservation $reservation, CancelReasonCode $code, ?string $reason = null): Reservation
    {
        // «Заказ не выдан» — вывод админа по спору, а не причина, которую
        // заведение может назвать само (правило 9).
        if (! in_array($code, CancelReasonCode::forPartner(), true)) {
            throw ValidationException::withMessages([
                'reasonCode' => __('Эту причину заведение выбрать не может.'),
            ]);
        }

        $reason = trim((string) $reason);

        // Свой текст нужен только для «Другое»; для остальных кодов причину
        // покупатель увидит подписью кода на своём языке.
        if ($code === CancelReasonCode::Other && $reason === '') {
            throw ValidationException::withMessages([
                'reasonText' => __('Напишите причину отмены.'),
            ]);
        }

        return DB::transaction(function () use ($reservation, $code, $reason) {
            $reservation = Reservation::with('offer')->lockForUpdate()->findOrFail($reservation->id);

            // Отменить можно только активную бронь: просроченную разбирают спор и админ.
            if (! $reservation->isActive()) {
                throw ValidationException::withMessages([
                    'reservation' => __('Эту бронь уже нельзя отменить.'),
                ]);
            }

            $reservation->status = ReservationStatus::Cancelled;
            $reservation->cancelled_at = now();
            $reservation->cancelled_by = CancelledBy::Partner;
            $reservation->cancel_reason_code = $code;
            $reservation->cancel_reason = $code === CancelReasonCode::Other ? $reason : null;
            $reservation->save();

            return $reservation;
        }, attempts: 3);
    }
}
