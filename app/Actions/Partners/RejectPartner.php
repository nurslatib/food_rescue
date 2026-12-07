<?php

namespace App\Actions\Partners;

use App\Enums\PartnerStatus;
use App\Models\Partner;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Отклонение заявки (правило 11). Заведение остаётся в базе со статусом
 * rejected: сотрудник видит в кабинете, что заявка отклонена.
 */
class RejectPartner
{
    /**
     * @throws ValidationException
     */
    public function handle(Partner $partner): Partner
    {
        return DB::transaction(function () use ($partner) {
            $partner = Partner::lockForUpdate()->findOrFail($partner->id);

            if ($partner->status !== PartnerStatus::Pending) {
                throw ValidationException::withMessages([
                    'partner' => __('Отклонить можно только заявку на модерации.'),
                ]);
            }

            $partner->status = PartnerStatus::Rejected;
            $partner->rejected_at = now();
            $partner->save();

            return $partner;
        }, attempts: 3);
    }
}
