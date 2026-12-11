<?php

use App\Actions\Offers\PublishOffer;
use App\Enums\OfferKind;
use App\Enums\OfferStatus;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;

// Бизнес-правила 1–3: скидка, окно выдачи, срок годности. Проверяем сам Action.

beforeEach(function () {
    // Фиксируем время: середина дня, чтобы окна не упирались в полночь.
    $this->travelTo(CarbonImmutable::parse('2026-12-03 15:00'));
    $this->partner = Partner::factory()->create();
});

function publishOffer(Partner $partner, array $overrides = [], ?Product $product = null): Offer
{
    return app(PublishOffer::class)->handle($partner, array_merge([
        'kind' => OfferKind::SurpriseBox,
        'title' => 'Сюрприз-бокс',
        'description' => null,
        'original_price' => 50000,
        'price' => 25000,
        'quantity_total' => 5,
        'pickup_start' => now()->addHour(),
        'pickup_end' => now()->addHours(3),
        'best_before' => null,
    ], $overrides), $product);
}

/**
 * Офер-товар публикуется только из товара каталога (своего заведения).
 */
function publishItem(Partner $partner, array $overrides = []): Offer
{
    return publishOffer($partner, ['kind' => OfferKind::Item, ...$overrides], Product::factory()->for($partner)->create());
}

test('публикует активный офер с полным остатком', function () {
    $offer = publishOffer($this->partner);

    expect($offer->status)->toBe(OfferStatus::Active)
        ->and($offer->partner_id)->toBe($this->partner->id)
        ->and($offer->quantity_available)->toBe(5)
        ->and($offer->quantity_total)->toBe(5);
});

test('скидка ровно 20% проходит', function () {
    $offer = publishOffer($this->partner, ['original_price' => 50000, 'price' => 40000]);

    expect($offer->exists)->toBeTrue();
});

test('скидка меньше 20% отклоняется', function () {
    // 100 сом → 80,01 сом: скидка 19,99%.
    expectValidationError(fn () => publishOffer($this->partner, ['original_price' => 10000, 'price' => 8001]), 'price');

    expect(Offer::count())->toBe(0);
});

test('минимальная скидка берётся из конфига', function () {
    config(['foodrescue.offer.min_discount_percent' => 50]);

    expectValidationError(fn () => publishOffer($this->partner, ['original_price' => 10000, 'price' => 6000]), 'price');
});

test('конец окна должен быть позже начала', function () {
    expectValidationError(fn () => publishOffer($this->partner, [
        'pickup_start' => now()->addHours(3),
        'pickup_end' => now()->addHours(3),
    ]), 'pickup_end');
});

test('окно, которое уже закончилось, отклоняется', function () {
    expectValidationError(fn () => publishOffer($this->partner, [
        'pickup_start' => now()->subHours(3),
        'pickup_end' => now()->subMinute(),
    ]), 'pickup_end');
});

test('окно должно закончиться не позже чем через 24 часа', function () {
    expectValidationError(fn () => publishOffer($this->partner, [
        'pickup_start' => now()->addHours(23),
        'pickup_end' => now()->addHours(24)->addMinute(),
    ]), 'pickup_end');

    $offer = publishOffer($this->partner, [
        'pickup_start' => now()->addHours(22),
        'pickup_end' => now()->addHours(24),
    ]);

    expect($offer->exists)->toBeTrue();
});

test('окно, которое уже идёт, можно опубликовать', function () {
    $offer = publishOffer($this->partner, [
        'pickup_start' => now()->subMinutes(10),
        'pickup_end' => now()->addHours(2),
    ]);

    expect($offer->exists)->toBeTrue();
});

test('товар с истёкшим сроком годности не публикуется', function () {
    expectValidationError(fn () => publishItem($this->partner, [
        'best_before' => today()->subDay(),
    ]), 'best_before');
});

test('товар без срока годности не публикуется', function () {
    expectValidationError(fn () => publishItem($this->partner), 'best_before');
});

test('окно выдачи товара не выходит за конец дня срока годности', function () {
    expectValidationError(fn () => publishItem($this->partner, [
        'best_before' => today(),
        'pickup_start' => today()->setTime(23, 0),
        'pickup_end' => today()->addDay()->setTime(1, 0),
    ]), 'pickup_end');
});

test('товар, годный сегодня, можно забрать до конца дня', function () {
    $offer = publishItem($this->partner, [
        'best_before' => today(),
        'pickup_start' => today()->setTime(22, 0),
        'pickup_end' => today()->endOfDay(),
    ]);

    expect($offer->best_before->toDateString())->toBe('2026-12-03');
});

test('у сюрприз-бокса срок годности не сохраняется', function () {
    $offer = publishOffer($this->partner, ['best_before' => today()->addDay()]);

    expect($offer->best_before)->toBeNull();
});

test('неодобренное или приостановленное заведение не публикует', function (string $state) {
    $partner = Partner::factory()->{$state}()->create();

    expect(fn () => publishOffer($partner))->toThrow(AuthorizationException::class);
})->with(['pending', 'suspended']);
