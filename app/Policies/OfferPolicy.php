<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Auth\Access\Response;

class OfferPolicy
{
    /**
     * Карточку офера видят все, включая гостей, но только у одобренного
     * заведения. Для остальных — 404, а не 403: незачем сообщать, что офер есть.
     */
    public function view(?User $user, Offer $offer): Response
    {
        return $offer->partner->isActive()
            ? Response::allow()
            : Response::denyAsNotFound();
    }

    /**
     * Бронирует покупатель. Сотрудник заведения тоже может бронировать как
     * покупатель (он им и был до заявки), но не оферы своего заведения:
     * иначе заведение могло бы выкупать своё само. Админ не бронирует.
     * Можно ли забронировать этот офер прямо сейчас, решает ReserveOffer.
     */
    public function reserve(User $user, Offer $offer): bool
    {
        return $user->hasRole(UserRole::Buyer)
            || ($user->hasRole(UserRole::Partner) && $user->partner_id !== $offer->partner_id);
    }

    /**
     * Публиковать может сотрудник заведения, одобренного админом.
     * Заявка на модерации и приостановленное заведение публиковать не могут.
     */
    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::Partner)
            && $user->partner !== null
            && $user->partner->isActive();
    }

    /**
     * Остановить продажу можно только офера своего заведения.
     * Можно ли сделать это прямо сейчас, решает StopOfferSales.
     */
    public function stopSales(User $user, Offer $offer): bool
    {
        return $user->hasRole(UserRole::Partner) && $user->partner_id === $offer->partner_id;
    }
}
