<?php

namespace Database\Factories;

use App\Enums\District;
use App\Enums\PartnerStatus;
use App\Enums\PartnerType;
use App\Models\Partner;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Partner>
 */
class PartnerFactory extends Factory
{
    /**
     * По умолчанию — одобренное заведение со случайной точкой в черте Бишкека.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->company(),
            'type' => fake()->randomElement(PartnerType::cases()),
            'description' => fake()->sentence(),
            'address' => fake()->streetAddress(),
            'district' => fake()->randomElement(District::cases()),
            'lat' => fake()->randomFloat(6, 42.840, 42.900),
            'lng' => fake()->randomFloat(6, 74.550, 74.650),
            'phone' => fake()->numerify('+9967########'),
            'status' => PartnerStatus::Active,
            'approved_at' => now()->subMonth(),
            'commission_rate_bp' => config('foodrescue.commission.default_rate_bp'),
            'rating_avg' => 0,
            'rating_count' => 0,
        ];
    }

    public function pending(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PartnerStatus::Pending,
            'approved_at' => null,
        ]);
    }

    public function suspended(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PartnerStatus::Suspended,
            'suspended_at' => now()->subDay(),
        ]);
    }

    public function rejected(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => PartnerStatus::Rejected,
            'approved_at' => null,
            'rejected_at' => now()->subDay(),
        ]);
    }
}
