<?php

namespace Database\Factories;

use App\Enums\CancelledBy;
use App\Enums\CancelReasonCode;
use App\Enums\DisputeReason;
use App\Enums\ReservationStatus;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * Фабрика не уменьшает остаток офера: это делает только ReserveOffer.
 * Если в тесте или сиде важен остаток, выставляйте его сами.
 *
 * @extends Factory<Reservation>
 */
class ReservationFactory extends Factory
{
    /**
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'offer_id' => Offer::factory(),
            'user_id' => User::factory(),
            'quantity' => 1,
            // Цена берётся из офера, к которому привязана бронь.
            'unit_price' => fn (array $attributes) => Offer::findOrFail((int) $attributes['offer_id'])->price,
            'total_price' => fn (array $attributes) => $attributes['unit_price'] * $attributes['quantity'],
            'commission_amount' => null,
            'pickup_code' => fake()->unique()->numerify(str_repeat('#', config('foodrescue.reservation.pickup_code_length'))),
            'status' => ReservationStatus::Reserved,
            'reserved_at' => now(),
            'picked_up_at' => null,
            'cancelled_at' => null,
            'no_show_at' => null,
        ];
    }

    public function pickedUp(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReservationStatus::PickedUp,
            'picked_up_at' => now(),
            // Ставка по умолчанию, округление до целого тыйына без float.
            'commission_amount' => fn (array $attributes) => intdiv(
                $attributes['total_price'] * config('foodrescue.commission.default_rate_bp') + 5000,
                10000,
            ),
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReservationStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => CancelledBy::Buyer,
        ]);
    }

    public function cancelledByPartner(CancelReasonCode $code = CancelReasonCode::SoldOut, ?string $reason = null): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReservationStatus::Cancelled,
            'cancelled_at' => now(),
            'cancelled_by' => CancelledBy::Partner,
            'cancel_reason_code' => $code,
            'cancel_reason' => $reason,
        ]);
    }

    public function noShow(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReservationStatus::NoShow,
            'no_show_at' => now(),
        ]);
    }

    /**
     * Покупатель оспорил no-show.
     */
    public function disputed(DisputeReason $reason = DisputeReason::PickedUp): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => ReservationStatus::Disputed,
            'no_show_at' => now(),
            'disputed_at' => now(),
            'dispute_reason' => $reason,
        ]);
    }
}
