<?php

namespace Database\Factories;

use App\Enums\Locale;
use App\Enums\UserRole;
use App\Models\Partner;
use App\Models\User;
use Illuminate\Database\Eloquent\Factories\Factory;
use Illuminate\Support\Facades\Hash;
use Illuminate\Support\Str;

/**
 * @extends Factory<User>
 */
class UserFactory extends Factory
{
    /**
     * The current password being used by the factory.
     */
    protected static ?string $password;

    /**
     * По умолчанию — обычный покупатель.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'name' => fake()->name(),
            'phone' => fake()->unique()->numerify('+9965########'),
            'email' => fake()->unique()->safeEmail(),
            'password' => static::$password ??= Hash::make('password'),
            'role' => UserRole::Buyer,
            'locale' => Locale::Ru,
            'no_show_count' => 0,
            'blocked_until' => null,
            'remember_token' => Str::random(10),
        ];
    }

    /**
     * Сотрудник заведения. Без аргумента создаётся новое заведение.
     */
    public function partner(?Partner $partner = null): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Partner,
            'partner_id' => $partner !== null ? $partner->id : Partner::factory(),
        ]);
    }

    public function admin(): static
    {
        return $this->state(fn (array $attributes) => [
            'role' => UserRole::Admin,
        ]);
    }

    /**
     * Покупатель, заблокированный за no-show.
     */
    public function blocked(): static
    {
        return $this->state(fn (array $attributes) => [
            'no_show_count' => config('foodrescue.no_show.threshold'),
            'blocked_until' => now()->addDays(config('foodrescue.no_show.block_days')),
        ]);
    }

    public function withoutEmail(): static
    {
        return $this->state(fn (array $attributes) => [
            'email' => null,
        ]);
    }

    public function kyrgyz(): static
    {
        return $this->state(fn (array $attributes) => [
            'locale' => Locale::Ky,
        ]);
    }
}
