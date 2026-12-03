<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Offer;
use App\Models\User;

class OfferPolicy
{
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
     * Снять с продажи можно только офер своего заведения.
     * Можно ли отменить его прямо сейчас, решает CancelOffer.
     */
    public function cancel(User $user, Offer $offer): bool
    {
        return $user->hasRole(UserRole::Partner) && $user->partner_id === $offer->partner_id;
    }
}
