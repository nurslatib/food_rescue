<?php

use App\Actions\Demo\RefreshDemoOffers;
use App\Enums\OfferStatus;
use App\Enums\ReservationStatus;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Console\Scheduling\Schedule;
use Illuminate\Support\Collection;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-11 09:00'));
    $this->seed();
});

/**
 * Демо-оферы: самый свежий офер каждого шаблона (так их находит и команда).
 *
 * @return Collection<int, Offer>
 */
function demoOffers(): Collection
{
    return Offer::with('partner', 'product')->get()
        ->filter(fn (Offer $offer) => collect(RefreshDemoOffers::TEMPLATES)->contains(
            fn (array $t) => $t['partner'] === $offer->partner->name
                && ($offer->product ? $offer->product->name : $offer->title) === $t['title'],
        ))
        ->groupBy(fn (Offer $offer) => $offer->partner_id.'|'.($offer->product_id ?? $offer->title))
        ->map(fn ($group) => $group->sortByDesc('id')->first())
        ->values();
}

test('в production без DEMO_MODE команда отказывает и ничего не меняет', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 12:00'));
    $before = Offer::orderBy('id')->get()->toArray();
    $this->app['env'] = 'production';
    config(['foodrescue.demo_mode' => false]);

    $this->artisan('demo:refresh')
        ->expectsOutputToContain('работает только в local/testing или при DEMO_MODE=true')
        ->assertExitCode(1);

    expect(Offer::orderBy('id')->get()->toArray())->toBe($before);
});

test('в production с DEMO_MODE=true команда работает', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-12 12:00'));
    $this->app['env'] = 'production';
    config(['foodrescue.demo_mode' => true]);

    $this->artisan('demo:refresh')->assertExitCode(0);

    expect(Offer::visibleToBuyers()->count())->toBe(5);
});

test('после команды демо-оферы активны, окно — от «30 минут назад» до 23:59 сегодня и проходит правила', function () {
    // Через двое суток все окна давно закончились, планировщик пометил оферы expired.
    $this->travelTo(CarbonImmutable::parse('2026-12-13 15:00'));
    $this->artisan('foodrescue:expire-offers');
    expect(Offer::visibleToBuyers()->count())->toBe(0);

    $this->artisan('demo:refresh')->assertExitCode(0);

    $demo = demoOffers();
    expect($demo)->toHaveCount(5);

    foreach ($demo as $offer) {
        expect($offer->status)->toBe(OfferStatus::Active)
            ->and($offer->pickup_start->format('Y-m-d H:i'))->toBe('2026-12-13 14:30')
            ->and($offer->pickup_end->format('Y-m-d H:i'))->toBe('2026-12-13 23:59')
            ->and($offer->isPickupNow())->toBeTrue()
            // Правило 2: окно кончается не позже 24 ч после публикации.
            ->and($offer->created_at->diffInHours($offer->pickup_end))->toBeLessThanOrEqual(24.0)
            // Правило 1: скидка не меньше 20% (цены не меняются, но проверим).
            ->and($offer->price <= $offer->original_price * 0.8)->toBeTrue();

        if ($offer->product_id !== null) {
            // Правило 3: срок годности — сегодня, окно не позже конца его дня.
            expect($offer->best_before->toDateString())->toBe('2026-12-13')
                ->and($offer->pickup_end->lte($offer->best_before->endOfDay()))->toBeTrue();
        }
    }

    expect(Offer::visibleToBuyers()->count())->toBe(5);
});

test('окно демо не переходит через полночь', function (string $now, string $start) {
    $this->travelTo(CarbonImmutable::parse($now));
    $this->artisan('demo:refresh');

    foreach (demoOffers() as $offer) {
        expect($offer->pickup_start->format('Y-m-d H:i'))->toBe($start)
            ->and($offer->pickup_end->format('Y-m-d H:i'))->toBe(CarbonImmutable::parse($now)->format('Y-m-d').' 23:59')
            ->and($offer->pickup_start->isSameDay($offer->pickup_end))->toBeTrue()
            ->and($offer->isPickupNow())->toBeTrue();
    }
})->with([
    // 00:10 − 30 мин = вчера 23:40 → начало дня.
    'сразу после полуночи' => ['2026-12-14 00:10', '2026-12-14 00:00'],
    'поздно вечером' => ['2026-12-13 23:45', '2026-12-13 23:15'],
]);

test('не-демо оферы команда не трогает', function () {
    $demoIds = demoOffers()->pluck('id');
    $other = Offer::factory()->expired()->for(Partner::where('name', 'Тёплый тандыр')->sole())->create(['title' => 'Своё предложение']);
    $before = Offer::whereNotIn('id', $demoIds)->orderBy('id')->get()->toArray();

    $this->travelTo(CarbonImmutable::parse('2026-12-13 15:00'));
    $this->artisan('demo:refresh');

    expect(Offer::whereNotIn('id', $demoIds)->orderBy('id')->get()->toArray())->toBe($before)
        ->and($other->fresh()->status)->toBe(OfferStatus::Expired);
});

test('повторный запуск идемпотентен: ни новых оферов, ни других значений', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-13 15:00'));
    $this->artisan('demo:refresh');
    $count = Offer::count();
    $after = Offer::orderBy('id')->get()->makeHidden('updated_at')->toArray();

    $this->artisan('demo:refresh');

    expect(Offer::count())->toBe($count)
        ->and(Offer::orderBy('id')->get()->makeHidden('updated_at')->toArray())->toBe($after);
});

test('активные брони не меняются, место за ними сохраняется', function () {
    $this->travel(1)->hours();
    $active = Reservation::active()->orderBy('id')->get();
    expect($active)->not->toBeEmpty();
    $before = $active->toArray();

    $this->artisan('demo:refresh');

    expect(Reservation::whereIn('id', $active->pluck('id'))->orderBy('id')->get()->toArray())->toBe($before);

    // Остаток = всего − штуки в активных бронях.
    foreach (demoOffers() as $offer) {
        $held = (int) Reservation::where('offer_id', $offer->id)->active()->sum('quantity');
        expect($offer->quantity_available)->toBe($offer->quantity_total - $held);
    }
});

test('просроченная бронь reserved после переноса окна не становится снова активной', function () {
    $box = demoOffers()->firstWhere('title', 'Сюрприз-бокс с выпечкой');
    $stale = Reservation::where('offer_id', $box->id)->where('status', ReservationStatus::Reserved)->firstOrFail();

    // Окно и запас 120 минут прошли, планировщик ещё не запускался.
    $this->travelTo($box->pickup_end->addMinutes(config('foodrescue.reservation.no_show_grace_minutes') + 1));
    expect($stale->fresh()->isActive())->toBeFalse();

    $this->artisan('demo:refresh');

    expect($stale->fresh()->status)->toBe(ReservationStatus::NoShow)
        ->and($stale->fresh()->isActive())->toBeFalse();
});

test('остановленную продажу команда не возобновляет, а публикует новое предложение', function () {
    $box = demoOffers()->firstWhere('title', 'Кофейный сюрприз-бокс');
    $box->forceFill(['status' => OfferStatus::Cancelled, 'cancelled_at' => now()])->save();
    $stopped = $box->fresh()->toArray();

    $this->artisan('demo:refresh');

    expect($box->fresh()->toArray())->toBe($stopped)
        ->and(Offer::visibleToBuyers()->where('title', 'Кофейный сюрприз-бокс')->count())->toBe(1);
});

test('по расписанию — раз в час и только при DEMO_MODE=true', function (bool $demoMode, bool $runs) {
    config(['foodrescue.demo_mode' => $demoMode]);

    $event = collect(app(Schedule::class)->events())
        ->first(fn ($event) => str_contains((string) $event->command, 'demo:refresh'));

    expect($event)->not->toBeNull()
        ->and($event->expression)->toBe('0 * * * *')
        ->and($event->filtersPass($this->app))->toBe($runs);
})->with([
    'DEMO_MODE=false' => [false, false],
    'DEMO_MODE=true' => [true, true],
]);
