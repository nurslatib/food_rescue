<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\User;

class ReservationPolicy
{
    /**
     * Бронь и её код выдачи видит только сам покупатель.
     */
    public function view(User $user, Reservation $reservation): bool
    {
        return $user->id === $reservation->user_id;
    }

    /**
     * Отменить можно только свою бронь и только пока не прошёл срок отмены
     * (Reservation::cancellableUntil). По этой же проверке «Мои брони» показывают
     * кнопку. CancelReservation повторяет проверку срока под блокировкой строки.
     */
    public function cancel(User $user, Reservation $reservation): bool
    {
        return $user->id === $reservation->user_id
            && $reservation->isCancellable();
    }

    /**
     * Оспорить no-show можно только по своей брони. Не истёк ли срок, решает OpenDispute.
     */
    public function dispute(User $user, Reservation $reservation): bool
    {
        return $user->id === $reservation->user_id;
    }

    /**
     * Спор разбирает только админ (правило 9).
     */
    public function resolveDispute(User $user): bool
    {
        return $user->hasRole(UserRole::Admin);
    }

    /**
     * Отзыв оставляется только по своей брони. Можно ли сейчас, решает SubmitReview.
     */
    public function review(User $user, Reservation $reservation): bool
    {
        return $user->id === $reservation->user_id;
    }

    /**
     * Подтвердить выдачу может только сотрудник заведения, чей это офер.
     * Приостановленное заведение тоже выдаёт: покупатель уже забронировал.
     */
    public function confirmPickup(User $user, Reservation $reservation): bool
    {
        return $this->isStaffOfReservationPartner($user, $reservation);
    }

    /**
     * Отменить бронь с причиной может сотрудник заведения, чей это офер.
     * Активна ли бронь, проверяет CancelReservationByPartner.
     */
    public function cancelByPartner(User $user, Reservation $reservation): bool
    {
        return $this->isStaffOfReservationPartner($user, $reservation);
    }

    /**
     * Телефон покупателя виден заведению только пока бронь активна:
     * после выдачи или отмены у заведения нет причин звонить.
     */
    public function viewBuyerPhone(User $user, Reservation $reservation): bool
    {
        return $reservation->isActive()
            && $this->isStaffOfReservationPartner($user, $reservation);
    }

    private function isStaffOfReservationPartner(User $user, Reservation $reservation): bool
    {
        return $user->hasRole(UserRole::Partner)
            && $user->partner_id === $reservation->offer->partner_id;
    }
}
