<?php

use App\Enums\District;
use App\Enums\PartnerType;
use App\Livewire\Feed;
use App\Models\Offer;
use App\Models\Partner;
use App\Support\Money;
use Carbon\CarbonImmutable;
use Livewire\Features\SupportLockedProperties\CannotUpdateLockedPropertyException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 15:00'));
});

/**
 * Офер заведения в заданной точке.
 */
function offerAt(float $lat, float $lng, array $partner = [], array $offer = []): Offer
{
    return Offer::factory()
        ->for(Partner::factory()->state(['lat' => $lat, 'lng' => $lng, ...$partner]))
        ->create($offer);
}

test('главная открывается гостю и показывает активные оферы', function () {
    offerAt(42.87, 74.60, offer: ['title' => 'Бокс у площади']);

    $this->get(route('home'))->assertOk()->assertSee('Бокс у площади');
});

test('оферы отсортированы по расстоянию от покупателя', function () {
    $far = offerAt(42.83, 74.65, offer: ['title' => 'Далеко']);
    $near = offerAt(42.8770, 74.6040, offer: ['title' => 'Рядом']);
    $middle = offerAt(42.86, 74.62, offer: ['title' => 'Средне']);

    $component = Livewire::test(Feed::class)->call('setLocation', 42.8765, 74.6037);

    expect($component->instance()->offers->pluck('id')->all())->toBe([$near->id, $middle->id, $far->id])
        ->and((float) $component->instance()->offers->first()->distance_km)->toBeLessThan(0.1);

    // От другой точки порядок меняется.
    $component->call('setLocation', 42.83, 74.65);

    expect($component->instance()->offers->first()->id)->toBe($far->id);
});

test('без геолокации расстояние считается от центра Бишкека', function () {
    $center = offerAt(config('foodrescue.map.default_lat'), config('foodrescue.map.default_lng'));
    offerAt(42.83, 74.65);

    $component = Livewire::test(Feed::class)->assertSet('located', false);

    // Без координат лента сортируется по времени выдачи (FeedSort::default),
    // но расстояние по-прежнему считается от центра города.
    expect((float) $component->instance()->offers->firstWhere('id', $center->id)->distance_km)->toBeLessThan(0.1);
});

test('координаты в Бишкеке принимаются', function () {
    Livewire::test(Feed::class)
        ->call('setLocation', 42.85, 74.58)
        ->assertSet('located', true)
        ->assertSet('outsideCity', false)
        ->assertSee('Сортировка по расстоянию от вас.')
        ->assertSet('lat', 42.85)
        ->assertSet('lng', 74.58);
});

test('координаты вне Бишкека и мусор заменяются центром города', function (float $lat, float $lng) {
    Livewire::test(Feed::class)
        ->call('setLocation', $lat, $lng)
        ->assertSet('located', false)
        ->assertSet('outsideCity', true)
        ->assertSet('lat', config('foodrescue.map.default_lat'))
        ->assertSet('lng', config('foodrescue.map.default_lng'))
        ->assertSee('Вы вне Бишкека, показываем от центра города.');
})->with([
    'Алматы' => [43.24, 76.89],
    'Ош' => [40.51, 72.80],
    'мусор' => [999, 74.6],
]);

test('координаты нельзя записать напрямую, минуя проверку', function (string $property) {
    Livewire::test(Feed::class)->set($property, 999);
})->with(['lat', 'lng', 'located', 'outsideCity'])->throws(CannotUpdateLockedPropertyException::class);

test('фильтр по типу заведения и району', function () {
    $bakery = offerAt(42.87, 74.60, ['type' => PartnerType::Bakery, 'district' => District::Leninsky]);
    $coffee = offerAt(42.87, 74.61, ['type' => PartnerType::Coffee, 'district' => District::Oktyabrsky]);

    $ids = fn ($component) => $component->instance()->offers->pluck('id')->all();

    expect($ids(Livewire::test(Feed::class)->set('type', 'bakery')))->toBe([$bakery->id])
        ->and($ids(Livewire::test(Feed::class)->set('district', 'oktyabrsky')))->toBe([$coffee->id])
        ->and($ids(Livewire::test(Feed::class)->set('type', 'coffee')->set('district', 'leninsky')))->toBe([])
        // Неизвестное значение из URL просто не фильтрует.
        ->and($ids(Livewire::test(Feed::class)->set('type', 'casino')))->toHaveCount(2);
});

test('фильтр «можно забрать сейчас»', function () {
    $now = offerAt(42.87, 74.60, offer: ['pickup_start' => now()->subMinutes(10), 'pickup_end' => now()->addHour()]);
    offerAt(42.87, 74.61, offer: ['pickup_start' => now()->addHour(), 'pickup_end' => now()->addHours(3)]);

    $component = Livewire::test(Feed::class)->set('pickupNow', true);

    expect($component->instance()->offers->pluck('id')->all())->toBe([$now->id]);
});

test('в ленте нет недоступных оферов', function () {
    $visible = offerAt(42.87, 74.60);
    Offer::factory()->soldOut()->create();
    Offer::factory()->expired()->create();
    Offer::factory()->cancelled()->create();
    // Активный, но окно уже закончилось: планировщик ещё не перевёл в expired.
    Offer::factory()->create(['pickup_start' => now()->subHours(2), 'pickup_end' => now()->subMinute()]);
    Offer::factory()->for(Partner::factory()->pending())->create();
    Offer::factory()->for(Partner::factory()->suspended())->create();

    expect(Livewire::test(Feed::class)->instance()->offers->pluck('id')->all())->toBe([$visible->id]);
});

test('режим карты отдаёт точки со ссылками на карточки', function () {
    $offer = offerAt(42.87, 74.60);

    $component = Livewire::test(Feed::class)->set('view', 'map')->assertSee('offersMap');

    expect($component->instance()->mapPoints())->toBe([[
        'lat' => 42.87,
        'lng' => 74.6,
        'partner' => $offer->partner->name,
        'title' => $offer->title,
        'price' => Money::format($offer->price),
        'url' => route('offers.show', $offer),
    ]]);
});

test('фильтры читаются из URL', function () {
    offerAt(42.87, 74.60, ['type' => PartnerType::Coffee], ['title' => 'Кофейный бокс']);
    offerAt(42.87, 74.61, ['type' => PartnerType::Bakery], ['title' => 'Хлебный бокс']);

    $this->get('/?type=coffee')->assertSee('Кофейный бокс')->assertDontSee('Хлебный бокс');
});
