<?php

namespace App\Actions\Partners;

use App\Enums\PartnerStatus;
use App\Models\Partner;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Одобрение заявки (правило 11): заведение становится видно покупателям
 * и может публиковать оферы. Одобрить можно и отклонённую заявку — если
 * отказ был ошибкой или заведение исправило данные. rejected_at остаётся историей.
 */
class ApprovePartner
{
    /**
     * @throws ValidationException
     */
    public function handle(Partner $partner): Partner
    {
        // Строку блокируем, чтобы два админа не приняли противоположные
        // решения по одной заявке одновременно: второй увидит уже новый статус.
        return DB::transaction(function () use ($partner) {
            $partner = Partner::lockForUpdate()->findOrFail($partner->id);

            if (! in_array($partner->status, [PartnerStatus::Pending, PartnerStatus::Rejected], true)) {
                throw ValidationException::withMessages([
                    'partner' => __('Одобрить можно только заявку на модерации или отклонённую.'),
                ]);
            }

            $partner->status = PartnerStatus::Active;
            $partner->approved_at = now();
            $partner->save();

            return $partner;
        }, attempts: 3);
    }
}
