<?php

namespace Database\Factories;

use App\Models\Partner;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Product>
 */
class ProductFactory extends Factory
{
    /**
     * По умолчанию — товар без фото с обычной ценой от 300 до 1500 сом.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        return [
            'partner_id' => Partner::factory(),
            'name' => 'Торт «Медовик»',
            'description' => 'Целый торт, 1 кг.',
            'image_path' => null,
            'thumb_path' => null,
            'default_original_price' => fake()->numberBetween(30, 150) * 1000,
            'archived_at' => null,
        ];
    }

    public function archived(): static
    {
        return $this->state(fn (array $attributes) => ['archived_at' => now()]);
    }

    /**
     * С путями к фото. Самих файлов нет: для тестов, где важны только пути.
     */
    public function withPhoto(): static
    {
        return $this->state(fn (array $attributes) => [
            'image_path' => 'products/1/'.fake()->sha1().'.webp',
            'thumb_path' => 'products/1/'.fake()->sha1().'.webp',
        ]);
    }
}
