<?php

namespace App\Policies;

use App\Enums\ReservationStatus;
use App\Enums\UserRole;
use App\Models\Reservation;
use App\Models\User;

class ReservationPolicy
{
    /**
     * Подтвердить выдачу может только сотрудник заведения, чей это офер.
     * Приостановленное заведение тоже выдаёт: покупатель уже забронировал.
     */
    public function confirmPickup(User $user, Reservation $reservation): bool
    {
        return $this->isStaffOfReservationPartner($user, $reservation);
    }

    /**
     * Телефон покупателя виден заведению только пока бронь активна:
     * после выдачи или отмены у заведения нет причин звонить.
     */
    public function viewBuyerPhone(User $user, Reservation $reservation): bool
    {
        return $reservation->status === ReservationStatus::Reserved
            && $this->isStaffOfReservationPartner($user, $reservation);
    }

    private function isStaffOfReservationPartner(User $user, Reservation $reservation): bool
    {
        return $user->hasRole(UserRole::Partner)
            && $user->partner_id === $reservation->offer->partner_id;
    }
}
