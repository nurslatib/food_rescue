<?php

namespace App\Actions\Partners;

use App\Enums\PartnerStatus;
use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * Заявка на подключение заведения. Заведение создаётся в статусе pending,
 * а пользователь сразу становится его сотрудником: так он видит кабинет
 * и статус заявки. Публиковать оферы он сможет после одобрения админом.
 */
class SubmitPartnerApplication
{
    /**
     * Email заявителя обязателен: SMS в MVP нет, и без email сотрудник
     * заведения не восстановит пароль от кабинета.
     *
     * @param  array{name: string, type: string, description: ?string, address: string, district: string, lat: float, lng: float, phone: string}  $data
     */
    public function handle(User $user, array $data, string $email): Partner
    {
        return DB::transaction(function () use ($user, $data, $email) {
            $partner = new Partner($data);
            $partner->status = PartnerStatus::Pending;
            $partner->commission_rate_bp = config('foodrescue.commission.default_rate_bp');
            $partner->save();

            $user->role = UserRole::Partner;
            $user->partner_id = $partner->id;
            $user->email = $email;
            $user->save();

            return $partner;
        });
    }
}
