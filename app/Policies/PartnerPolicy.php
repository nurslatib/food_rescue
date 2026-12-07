<?php

namespace App\Policies;

use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\User;

class PartnerPolicy
{
    /**
     * Заявку на подключение подаёт покупатель, у которого ещё нет заведения.
     * После заявки он становится партнёром, поэтому вторую подать не сможет.
     * Свои брони он при этом не теряет: партнёр бронирует как покупатель (OfferPolicy::reserve).
     */
    public function create(User $user): bool
    {
        return $user->hasRole(UserRole::Buyer) && $user->partner_id === null;
    }

    /**
     * Работать в кабинете заведения могут только его сотрудники.
     */
    public function manage(User $user, Partner $partner): bool
    {
        return $user->hasRole(UserRole::Partner) && $user->partner_id === $partner->id;
    }

    /**
     * Одобрять, отклонять, приостанавливать и возобновлять заведения может только админ.
     */
    public function moderate(User $user): bool
    {
        return $user->hasRole(UserRole::Admin);
    }

    /**
     * Отчёт по комиссии всех заведений и метрики видит только админ.
     */
    public function viewReports(User $user): bool
    {
        return $user->hasRole(UserRole::Admin);
    }
}
