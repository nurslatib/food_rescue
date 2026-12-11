<?php

use App\Livewire\Buyer\MyReservations;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use App\Queries\BuyerSavings;
use App\Support\Money;
use Illuminate\Support\Carbon;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

// --- «Вы спасли N боксов и сэкономили X сом» ---

test('экономия считается только по выданным броням и в тыйынах', function () {
    $buyer = User::factory()->create();

    // 2 шт. × (500 − 250 сом) = 500 сом экономии.
    $offer = Offer::factory()->create(['original_price' => 50_000, 'price' => 25_000]);
    Reservation::factory()->for($buyer)->for($offer)->pickedUp()->create(['quantity' => 2]);

    // 1 шт. × (300 − 200 сом) = 100 сом. Итого 3 бокса, 600 сом = 60 000 тыйын.
    $other = Offer::factory()->create(['original_price' => 30_000, 'price' => 20_000]);
    Reservation::factory()->for($buyer)->for($other)->pickedUp()->create();

    // Не выданные — не спасённая еда, в сумму не входят.
    Reservation::factory()->for($buyer)->for($offer)->create();
    Reservation::factory()->for($buyer)->for($offer)->cancelled()->create();
    Reservation::factory()->for($buyer)->for($offer)->noShow()->create();
    // Чужая выданная бронь тоже не входит.
    Reservation::factory()->for($offer)->pickedUp()->create();

    expect(BuyerSavings::for($buyer))->toBe(['boxes' => 3, 'saved' => 60_000]);
});

test('плашки экономии нет, пока ничего не получено', function () {
    $buyer = User::factory()->create();
    Reservation::factory()->for($buyer)->noShow()->create();

    expect(BuyerSavings::for($buyer))->toBe(['boxes' => 0, 'saved' => 0]);

    $this->actingAs($buyer)->get(route('reservations.index'))
        ->assertOk()
        ->assertDontSee('data-test="savings"', false);
});

test('плашка экономии показывает число боксов и сумму в сомах', function () {
    $buyer = User::factory()->create();
    $offer = Offer::factory()->create(['original_price' => 50_000, 'price' => 25_000]);
    Reservation::factory()->for($buyer)->for($offer)->pickedUp()->create(['quantity' => 2]);

    $this->actingAs($buyer)->get(route('reservations.index'))
        ->assertSee('data-test="savings"', false)
        ->assertSee('Вы спасли 2 бокса')
        ->assertSee(Money::format(50_000));
});

// --- Срок отмены: min(max(начало выдачи, бронь + 10 мин), конец выдачи) ---

test('срок отмены — начало выдачи, если бронь сделана задолго до него', function () {
    $offer = Offer::factory()->create(['pickup_start' => '2026-12-11 18:00', 'pickup_end' => '2026-12-11 20:00']);

    expect(Reservation::cancelDeadline($offer, Carbon::parse('2026-12-11 12:00'))->format('H:i'))->toBe('18:00');
});

test('срок отмены — бронь + 10 минут, если выдача уже идёт', function () {
    $offer = Offer::factory()->create(['pickup_start' => '2026-12-11 18:00', 'pickup_end' => '2026-12-11 20:00']);

    expect(Reservation::cancelDeadline($offer, Carbon::parse('2026-12-11 18:30'))->format('H:i'))->toBe('18:40');
});

test('срок отмены не позже конца выдачи', function () {
    $offer = Offer::factory()->create(['pickup_start' => '2026-12-11 18:00', 'pickup_end' => '2026-12-11 20:00']);

    expect(Reservation::cancelDeadline($offer, Carbon::parse('2026-12-11 19:55'))->format('H:i'))->toBe('20:00');
});

test('у неактивной брони срока отмены нет', function () {
    expect(Reservation::factory()->pickedUp()->create()->cancellableUntil())->toBeNull()
        ->and(Reservation::factory()->cancelled()->create()->cancellableUntil())->toBeNull();
});

test('кнопка отмены, policy и isCancellable согласованы на границах', function (string $now, bool $expected) {
    $buyer = User::factory()->create();
    $offer = Offer::factory()->create(['pickup_start' => '2026-12-11 18:00', 'pickup_end' => '2026-12-11 20:00']);
    $reservation = Reservation::factory()->for($buyer)->for($offer)->create(['reserved_at' => '2026-12-11 12:00']);

    $this->travelTo($now);

    expect($reservation->fresh()->isCancellable())->toBe($expected)
        ->and($buyer->can('cancel', $reservation->fresh()))->toBe($expected);

    $response = $this->actingAs($buyer)->get(route('reservations.index'));

    if ($expected) {
        $response->assertSee('cancel-reservation-'.$reservation->id)->assertSee('Отменить можно до 18:00');
    } else {
        $response->assertDontSee('cancel-reservation-'.$reservation->id)->assertSee('отменить нельзя');
    }
})->with([
    'минута до начала выдачи' => ['2026-12-11 17:59', true],
    'ровно начало выдачи' => ['2026-12-11 18:00', false],
    'выдача идёт' => ['2026-12-11 18:30', false],
]);

test('в первые 10 минут после брони во время выдачи отменить можно, срок — бронь + 10 мин', function () {
    $buyer = User::factory()->create();
    $offer = Offer::factory()->create(['pickup_start' => '2026-12-11 18:00', 'pickup_end' => '2026-12-11 20:00']);
    $reservation = Reservation::factory()->for($buyer)->for($offer)->create(['reserved_at' => '2026-12-11 18:30']);

    $this->travelTo('2026-12-11 18:35');

    $this->actingAs($buyer)->get(route('reservations.index'))
        ->assertSee('cancel-reservation-'.$reservation->id)
        ->assertSee('Отменить можно до 18:40');
});

// --- История: страницы по 20 и без N+1 ---

test('история показывает 20 броней на странице, остальные — на следующей', function () {
    $buyer = User::factory()->create();
    $reservations = Reservation::factory()->for($buyer)->pickedUp()->count(21)
        ->sequence(fn ($sequence) => ['reserved_at' => now()->subDays(30 - $sequence->index)])
        ->create();
    // Самая старая бронь (index 0) — на второй странице.
    $oldest = $reservations->first();

    Livewire::actingAs($buyer)->test(MyReservations::class)
        ->assertDontSee('past-t-'.$oldest->id)
        ->call('nextPage')
        ->assertSee('past-t-'.$oldest->id);
});

test('число запросов истории не растёт с числом броней', function () {
    $countQueries = function (User $buyer): int {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->actingAs($buyer)->get(route('reservations.index'))->assertOk();
        $count = count(DB::getQueryLog());
        DB::disableQueryLog();

        return $count;
    };

    $few = User::factory()->create();
    Reservation::factory()->for($few)->pickedUp()->count(2)->create();

    $many = User::factory()->create();
    Reservation::factory()->for($many)->pickedUp()->count(12)->create();
    Reservation::factory()->for($many)->noShow()->count(3)->create();

    expect($countQueries($many))->toBe($countQueries($few));
});
