<?php

use App\Enums\OfferStatus;
use App\Models\Offer;
use App\Models\Partner;
use Carbon\CarbonImmutable;

// Правило «офер можно забронировать» записано дважды: скоупом для SQL
// (visibleToBuyers) и методом для одного офера (isReservable). Тест следит,
// чтобы они не разошлись.

test('скоуп visibleToBuyers и метод isReservable согласуются', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 15:00'));

    $expected = [
        'обычный бокс' => true,
        'товар, годен до сегодня' => true,
        'окно выдачи уже идёт' => true,
        'распродан' => false,
        'активен, но остаток 0' => false,
        'истёк' => false,
        'окно закончилось, статус ещё active' => false,
        'снят с продажи' => false,
        'заведение на модерации' => false,
        'заведение приостановлено' => false,
        'товар с истёкшим сроком годности' => false,
    ];

    $offers = [
        'обычный бокс' => Offer::factory()->create(),
        'товар, годен до сегодня' => Offer::factory()->item()->create(),
        'окно выдачи уже идёт' => Offer::factory()->create([
            'pickup_start' => now()->subHour(), 'pickup_end' => now()->addHour(),
        ]),
        'распродан' => Offer::factory()->soldOut()->create(),
        'активен, но остаток 0' => Offer::factory()->create(['quantity_available' => 0]),
        'истёк' => Offer::factory()->expired()->create(),
        // Планировщик ещё не успел пометить офер истёкшим.
        'окно закончилось, статус ещё active' => Offer::factory()->expired()->create(['status' => OfferStatus::Active]),
        'снят с продажи' => Offer::factory()->cancelled()->create(),
        'заведение на модерации' => Offer::factory()->for(Partner::factory()->pending())->create(),
        'заведение приостановлено' => Offer::factory()->for(Partner::factory()->suspended())->create(),
        // Такой офер не опубликовать через PublishOffer, но в базе он может оказаться.
        'товар с истёкшим сроком годности' => Offer::factory()->item()->create(['best_before' => today()->subDay()]),
    ];

    $visibleIds = Offer::visibleToBuyers()->pluck('id')->all();

    foreach ($offers as $case => $offer) {
        $offer = $offer->fresh('partner');

        expect($offer->isReservable())->toBe($expected[$case], "isReservable: {$case}")
            ->and(in_array($offer->id, $visibleIds, true))->toBe($expected[$case], "visibleToBuyers: {$case}");
    }
});
