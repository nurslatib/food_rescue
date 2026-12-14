<?php

use App\Enums\OfferKind;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Database\Seeders\DemoOffersSeeder;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11 09:00'));
});

test('после полного сида в ленте 4–6 предложений: есть бокс и товар из каталога, разные типы заведений', function () {
    $this->seed();

    $feed = Offer::visibleToBuyers()->with('partner')->get();

    expect($feed->count())->toBeGreaterThanOrEqual(4)->toBeLessThanOrEqual(6)
        ->and($feed->where('kind', OfferKind::SurpriseBox)->isNotEmpty())->toBeTrue()
        ->and($feed->where('kind', OfferKind::Item)->whereNotNull('product_id')->isNotEmpty())->toBeTrue()
        ->and($feed->map(fn (Offer $offer) => $offer->partner->type)->unique()->count())->toBeGreaterThanOrEqual(3);
});

test('у «Тёплого тандыра» 3–4 товара без фото и один офер-товар из каталога', function () {
    $this->seed();

    $tandyr = Partner::where('name', 'Тёплый тандыр')->sole();
    $products = $tandyr->products;

    expect($products->count())->toBeGreaterThanOrEqual(3)->toBeLessThanOrEqual(4)
        ->and($products->whereNotNull('image_path'))->toBeEmpty()
        ->and($tandyr->offers()->whereNotNull('product_id')->count())->toBe(1);
});

test('повторный запуск в тот же день не создаёт дублей и не трогает брони', function () {
    $this->seed();
    $offers = Offer::count();
    $reservations = Reservation::count();

    $this->travel(30)->minutes();
    $this->seed(DemoOffersSeeder::class);

    expect(Offer::count())->toBe($offers)
        ->and(Reservation::count())->toBe($reservations);
});

test('окно демо-предложений — сутки: вечером лента ещё полная', function () {
    $this->seed();

    $this->travelTo(CarbonImmutable::parse('2026-12-11 23:00'));

    expect(Offer::visibleToBuyers()->count())->toBe(5);
});

test('когда окна прошли, повторный запуск снова наполняет ленту без дублей', function () {
    $this->seed();
    $offers = Offer::count();

    // Окно 08:30 → 08:30 следующего дня; в 10:00 оно уже закончилось.
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00'));
    $this->artisan('foodrescue:expire-offers');
    expect(Offer::visibleToBuyers()->count())->toBe(0);

    $this->seed(DemoOffersSeeder::class);

    expect(Offer::visibleToBuyers()->count())->toBe(5)
        ->and(Offer::count())->toBe($offers);
});

test('отдельный запуск не трогает остальные данные', function () {
    $this->seed();
    $this->travelTo(CarbonImmutable::parse('2026-12-12 10:00'));

    $before = [User::count(), Partner::count(), Reservation::count(), Product::count()];
    $this->seed(DemoOffersSeeder::class);

    expect([User::count(), Partner::count(), Reservation::count(), Product::count()])->toBe($before);
});

test('на базе без сидов ничего не ломает и ничего не создаёт', function () {
    $this->seed(DemoOffersSeeder::class);

    expect(Offer::count())->toBe(0)->and(Product::count())->toBe(0);
});

test('поздно вечером окно товара не выходит за конец дня срока годности', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11 22:30'));
    $this->seed();

    $item = Offer::whereNotNull('product_id')->sole();

    expect($item->pickup_end->lte($item->best_before->endOfDay()))->toBeTrue();
});
