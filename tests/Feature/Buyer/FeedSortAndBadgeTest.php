<?php

use App\Enums\FeedSort;
use App\Enums\OfferBadge;
use App\Livewire\Feed;
use App\Models\Offer;
use App\Models\Partner;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 15:00'));
});

/**
 * Офер, который идёт в ленту: остаток и окно выдачи задаются параметрами.
 */
function feedOffer(array $attributes = [], array $partner = []): Offer
{
    return Offer::factory()->for(Partner::factory()->state($partner))->create($attributes);
}

// --- Бейдж карточки -------------------------------------------------------

test('бейдж «Осталось N» при остатке на пороге и ниже, даже если окно идёт', function (int $left) {
    $offer = feedOffer(['quantity_total' => 5, 'quantity_available' => $left, 'pickup_start' => now()->subHour(), 'pickup_end' => now()->addHour()]);

    expect(OfferBadge::for($offer, now()))->toBe(OfferBadge::LowStock)
        ->and(OfferBadge::LowStock->label($offer))->toBe("Осталось {$left}");
})->with([
    'ровно порог (2)' => 2,
    'ниже порога' => 1,
]);

test('бейдж «Можно забрать сейчас», если остаток выше порога и окно идёт', function () {
    $offer = feedOffer(['quantity_total' => 5, 'quantity_available' => 3, 'pickup_start' => now()->subHour(), 'pickup_end' => now()->addHour()]);

    expect(OfferBadge::for($offer, now()))->toBe(OfferBadge::PickupNow);
});

test('без бейджа: остаток выше порога, окно ещё не началось', function () {
    $offer = feedOffer(['quantity_total' => 5, 'quantity_available' => 3, 'pickup_start' => now()->addHour(), 'pickup_end' => now()->addHours(3)]);

    expect(OfferBadge::for($offer, now()))->toBeNull();
});

test('порог берётся из конфига', function () {
    config(['foodrescue.low_stock_threshold' => 3]);
    $offer = feedOffer(['quantity_total' => 5, 'quantity_available' => 3, 'pickup_start' => now()->addHour(), 'pickup_end' => now()->addHours(3)]);

    expect(OfferBadge::for($offer, now()))->toBe(OfferBadge::LowStock);
});

test('«Можно забрать сейчас» на границах окна: начало включительно, конец — нет', function () {
    $offer = feedOffer([
        'quantity_total' => 5, 'quantity_available' => 5,
        'pickup_start' => CarbonImmutable::parse('2026-12-03 16:00'),
        'pickup_end' => CarbonImmutable::parse('2026-12-03 18:00'),
    ]);

    expect(OfferBadge::for($offer, CarbonImmutable::parse('2026-12-03 15:59:59')))->toBeNull()
        ->and(OfferBadge::for($offer, CarbonImmutable::parse('2026-12-03 16:00')))->toBe(OfferBadge::PickupNow)
        ->and(OfferBadge::for($offer, CarbonImmutable::parse('2026-12-03 17:59:59')))->toBe(OfferBadge::PickupNow)
        ->and(OfferBadge::for($offer, CarbonImmutable::parse('2026-12-03 18:00')))->toBeNull();
});

test('в карточке ровно один бейдж', function () {
    feedOffer(['quantity_total' => 5, 'quantity_available' => 1, 'pickup_start' => now()->subHour(), 'pickup_end' => now()->addHour()]);

    $html = $this->get(route('home'))->getContent();

    expect(substr_count($html, 'data-test="offer-badge"'))->toBe(1)
        ->and($html)->toContain('Осталось 1')
        ->and($html)->not->toContain('Можно забрать сейчас</span>');
});

// --- Фильтр «Забрать сейчас» ---------------------------------------------

test('фильтр «Забрать сейчас» на границах окна', function (string $now, bool $listed) {
    $offer = feedOffer([
        'pickup_start' => CarbonImmutable::parse('2026-12-03 16:00'),
        'pickup_end' => CarbonImmutable::parse('2026-12-03 18:00'),
    ]);
    $this->travelTo(CarbonImmutable::parse($now));

    $ids = Livewire::test(Feed::class)->set('pickupNow', true)->instance()->offers->pluck('id')->all();

    expect($ids)->toBe($listed ? [$offer->id] : []);
})->with([
    'за секунду до начала' => ['2026-12-03 15:59:59', false],
    'ровно в начало окна' => ['2026-12-03 16:00:00', true],
    'за секунду до конца' => ['2026-12-03 17:59:59', true],
    'ровно в конец окна' => ['2026-12-03 18:00:00', false],
]);

// --- Сортировка -----------------------------------------------------------

test('сортировка по умолчанию: без координат — по времени, с координатами — ближайшие', function () {
    expect(FeedSort::default(false))->toBe(FeedSort::Soonest)
        ->and(FeedSort::default(true))->toBe(FeedSort::Nearest);

    $component = Livewire::test(Feed::class);
    expect($component->instance()->sortOrder())->toBe(FeedSort::Soonest);

    $component->call('setLocation', 42.87, 74.60);
    expect($component->instance()->sortOrder())->toBe(FeedSort::Nearest);
});

test('неизвестная сортировка и «ближайшие» без координат — сортировка по умолчанию', function () {
    expect(FeedSort::fromInput('random()', false))->toBe(FeedSort::Soonest)
        ->and(FeedSort::fromInput(null, true))->toBe(FeedSort::Nearest)
        ->and(FeedSort::fromInput('nearest', false))->toBe(FeedSort::Soonest)
        ->and(FeedSort::fromInput('discount', false))->toBe(FeedSort::Discount);

    // Мусор из URL сбрасывается в свойстве, а не уходит в запрос.
    Livewire::withQueryParams(['sort' => 'id; drop table offers'])
        ->test(Feed::class)
        ->assertSet('sort', '');
});

test('«Сначала ближайшие» есть в списке только с координатами', function () {
    expect(FeedSort::options(false))->not->toHaveKey('nearest')
        ->and(FeedSort::options(true))->toHaveKey('nearest');

    $this->get(route('home'))->assertDontSee('value="nearest"', escape: false);
});

test('сортировка по времени выдачи, при равном времени — по id', function () {
    $late = feedOffer(['pickup_start' => now()->addHours(2), 'pickup_end' => now()->addHours(4)]);
    $first = feedOffer(['pickup_start' => now()->addHour(), 'pickup_end' => now()->addHours(3)]);
    $second = feedOffer(['pickup_start' => now()->addHour(), 'pickup_end' => now()->addHours(3)]);

    $ids = Livewire::test(Feed::class)->set('sort', 'soonest')->instance()->offers->pluck('id')->all();

    expect($ids)->toBe([$first->id, $second->id, $late->id]);
});

test('сортировка по скидке: большая скидка выше', function () {
    $small = feedOffer(['original_price' => 10000, 'price' => 8000]); // 20%
    $big = feedOffer(['original_price' => 10000, 'price' => 3000]);   // 70%
    $middle = feedOffer(['original_price' => 30000, 'price' => 15000]); // 50%

    $ids = Livewire::test(Feed::class)->set('sort', 'discount')->instance()->offers->pluck('id')->all();

    expect($ids)->toBe([$big->id, $middle->id, $small->id]);
});

test('фильтры из URL проверяются: неизвестные значения сбрасываются', function () {
    Livewire::withQueryParams(['type' => 'casino', 'district' => 'mars', 'view' => 'table'])
        ->test(Feed::class)
        ->assertSet('type', '')
        ->assertSet('district', '')
        ->assertSet('view', 'list');
});

test('карточка ведёт на предложение с фильтрами ленты, «← Все предложения» их возвращает', function () {
    $offer = feedOffer(partner: ['type' => 'bakery']);

    Livewire::withQueryParams(['type' => 'bakery', 'now' => '0', 'sort' => 'discount'])
        ->test(Feed::class)
        ->assertSee(route('offers.show', ['offer' => $offer, 'type' => 'bakery', 'sort' => 'discount']));

    expect(Feed::sanitizeQuery(['type' => 'bakery', 'sort' => 'evil', 'now' => '1', 'x' => 'y']))
        ->toBe(['type' => 'bakery', 'now' => '1']);
});

test('пустая лента: понятный текст и кнопка «Сбросить фильтры»', function () {
    feedOffer(partner: ['type' => 'bakery']);

    Livewire::test(Feed::class)
        ->set('type', 'coffee')
        ->assertSee('Сейчас нет предложений рядом. Загляните ближе к вечеру')
        ->call('resetFilters')
        ->assertSet('type', '')
        ->assertDontSee('Сейчас нет предложений рядом');
});

test('на странице предложения остаток красный, только когда его мало', function (int $left, bool $urgent) {
    $offer = Offer::factory()->create(['quantity_total' => 6, 'quantity_available' => $left]);

    expect($offer->isLowStock())->toBe($urgent);

    $html = $this->get(route('offers.show', $offer))->assertOk()->getContent();
    // Иконка остатка — последняя иконка (size-10) перед строкой «Осталось N из M».
    $factsBlock = substr($html, max(0, strpos($html, 'data-test="quantity-available"') - 1500), 1500);
    $lastIcon = substr($factsBlock, strrpos($factsBlock, 'size-10') ?: 0);

    expect(str_contains($lastIcon, 'bg-fr-urgent-bg'))->toBe($urgent);
})->with([
    'осталось 2 — мало' => [2, true],
    'осталось 6 из 6 — не мало' => [6, false],
]);
