<?php

namespace App\Actions\Partners;

use App\Enums\PartnerStatus;
use App\Models\Partner;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Приостановка заведения (правило 11): его оферы сразу пропадают из ленты
 * (скоуп Offer::visibleToBuyers смотрит на статус заведения). Уже сделанные
 * брони остаются в силе — их можно выдать или отменить с причиной.
 */
class SuspendPartner
{
    /**
     * @throws ValidationException
     */
    public function handle(Partner $partner): Partner
    {
        return DB::transaction(function () use ($partner) {
            $partner = Partner::lockForUpdate()->findOrFail($partner->id);

            // Заявку на модерации не приостанавливают, а одобряют или отклоняют.
            if ($partner->status !== PartnerStatus::Active) {
                throw ValidationException::withMessages([
                    'partner' => __('Приостановить можно только одобренное заведение.'),
                ]);
            }

            $partner->status = PartnerStatus::Suspended;
            $partner->suspended_at = now();
            $partner->save();

            return $partner;
        }, attempts: 3);
    }
}
