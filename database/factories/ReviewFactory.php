<?php

namespace Database\Factories;

use App\Models\Reservation;
use App\Models\Review;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Review>
 */
class ReviewFactory extends Factory
{
    /**
     * Покупатель и заведение берутся из брони.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'reservation_id' => Reservation::factory()->pickedUp(),
            'user_id' => fn (array $attributes) => Reservation::findOrFail((int) $attributes['reservation_id'])->user_id,
            'partner_id' => fn (array $attributes) => Reservation::with('offer')->findOrFail((int) $attributes['reservation_id'])->offer->partner_id,
            'rating' => fake()->numberBetween(1, 5),
            'comment' => fake()->optional()->sentence(),
        ];
    }
}
