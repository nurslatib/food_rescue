<?php

namespace App\Queries;

use App\Enums\ReservationStatus;
use App\Models\User;
use Illuminate\Support\Facades\DB;

/**
 * «Вы спасли N боксов и сэкономили X сом» в «Моих бронях». Один SQL-запрос
 * только по выданным броням: отменённые и неполученные — не спасённая еда.
 */
class BuyerSavings
{
    /**
     * boxes — сколько штук получено; saved — экономия в тыйынах:
     * Σ (original_price − price) × quantity по оферам этих броней.
     *
     * @return array{boxes: int, saved: int}
     */
    public static function for(User $user): array
    {
        $row = DB::table('reservations')
            ->join('offers', 'offers.id', '=', 'reservations.offer_id')
            ->where('reservations.user_id', $user->id)
            ->where('reservations.status', ReservationStatus::PickedUp->value)
            ->selectRaw('coalesce(sum(reservations.quantity), 0) as boxes')
            ->selectRaw('coalesce(sum((offers.original_price - offers.price) * reservations.quantity), 0) as saved')
            ->first();

        return [
            'boxes' => (int) $row?->boxes,
            'saved' => (int) $row?->saved,
        ];
    }
}
