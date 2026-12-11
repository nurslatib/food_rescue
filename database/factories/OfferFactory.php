<?php

namespace Database\Factories;

use App\Enums\OfferKind;
use App\Enums\OfferStatus;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Product;
use Illuminate\Database\Eloquent\Factories\Factory;

/**
 * @extends Factory<Offer>
 */
class OfferFactory extends Factory
{
    /**
     * По умолчанию — активный сюрприз-бокс со скидкой 50%,
     * забрать можно через час, окно выдачи 2 часа.
     *
     * @return array<string, mixed>
     */
    public function definition(): array
    {
        // Целые сомы от 300 до 1500, переведённые в тыйыны.
        $originalPrice = fake()->numberBetween(30, 150) * 1000;
        $quantity = fake()->numberBetween(3, 8);
        $start = now()->addHour()->startOfHour();

        return [
            'partner_id' => Partner::factory(),
            'kind' => OfferKind::SurpriseBox,
            'title' => 'Сюрприз-бокс',
            'description' => 'Выпечка и десерты, оставшиеся к концу дня.',
            'original_price' => $originalPrice,
            'price' => intdiv($originalPrice, 2),
            'quantity_total' => $quantity,
            'quantity_available' => $quantity,
            'pickup_start' => $start,
            'pickup_end' => $start->addHours(2),
            'best_before' => null,
            'status' => OfferStatus::Active,
            'cancelled_at' => null,
        ];
    }

    /**
     * Конкретный товар, годный до конца сегодняшнего дня.
     */
    public function item(): static
    {
        return $this->state(fn (array $attributes) => [
            'kind' => OfferKind::Item,
            'title' => 'Торт «Медовик»',
            'description' => 'Целый торт, 1 кг.',
            'best_before' => today(),
        ]);
    }

    /**
     * Офер-товар из каталога: копирует название, описание, цену и фото товара,
     * как это делает PublishOffer.
     */
    public function fromProduct(Product $product): static
    {
        return $this->state(fn (array $attributes) => [
            'partner_id' => $product->partner_id,
            'product_id' => $product->id,
            'kind' => OfferKind::Item,
            'title' => $product->name,
            'description' => $product->description,
            'image_path' => $product->image_path,
            'thumb_path' => $product->thumb_path,
            'original_price' => $product->default_original_price ?? $attributes['original_price'],
            'price' => intdiv($product->default_original_price ?? $attributes['original_price'], 2),
            'best_before' => today(),
        ]);
    }

    public function soldOut(): static
    {
        return $this->state(fn (array $attributes) => [
            'quantity_available' => 0,
            'status' => OfferStatus::SoldOut,
        ]);
    }

    /**
     * Окно выдачи уже закончилось.
     */
    public function expired(): static
    {
        return $this->state(fn (array $attributes) => [
            'pickup_start' => now()->subHours(3),
            'pickup_end' => now()->subHour(),
            'status' => OfferStatus::Expired,
        ]);
    }

    public function cancelled(): static
    {
        return $this->state(fn (array $attributes) => [
            'status' => OfferStatus::Cancelled,
            'cancelled_at' => now(),
        ]);
    }
}
