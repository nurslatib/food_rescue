<?php

namespace App\Actions\Partners;

use App\Enums\PartnerStatus;
use App\Models\Partner;
use Illuminate\Support\Facades\DB;
use Illuminate\Validation\ValidationException;

/**
 * Возобновление приостановленного заведения. suspended_at не стираем:
 * это метка последней приостановки, она нужна для истории.
 */
class ResumePartner
{
    /**
     * @throws ValidationException
     */
    public function handle(Partner $partner): Partner
    {
        return DB::transaction(function () use ($partner) {
            $partner = Partner::lockForUpdate()->findOrFail($partner->id);

            if ($partner->status !== PartnerStatus::Suspended) {
                throw ValidationException::withMessages([
                    'partner' => __('Возобновить можно только приостановленное заведение.'),
                ]);
            }

            $partner->status = PartnerStatus::Active;
            $partner->save();

            return $partner;
        }, attempts: 3);
    }
}
