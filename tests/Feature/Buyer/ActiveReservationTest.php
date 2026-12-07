<?php

use App\Actions\Reservations\ConfirmPickup;
use App\Actions\Reservations\ReserveOffer;
use App\Enums\ReservationStatus;
use App\Livewire\Partner\Pickup;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

// Правило 4: активная бронь — reserved и pickup_end + no_show_grace_minutes не прошло.

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 20:00'));
    $this->grace = config('foodrescue.reservation.no_show_grace_minutes');
});

/**
 * Бронь на офер, окно которого закончилось $minutesAgo минут назад.
 */
function reservationEndedAgo(int $minutesAgo, array $attributes = []): Reservation
{
    $offer = Offer::factory()->create([
        'pickup_start' => now()->subMinutes($minutesAgo)->subHours(2),
        'pickup_end' => now()->subMinutes($minutesAgo),
    ]);

    return Reservation::factory()->for($offer)->create($attributes);
}

test('скоуп active() и метод isActive() согласуются', function () {
    $expected = [
        'окно ещё не началось' => true,
        'окно идёт' => true,
        'окно закончилось 119 минут назад' => true,
        'окно закончилось 121 минуту назад' => false,
        'выдана' => false,
        'отменена' => false,
        'no-show' => false,
    ];

    $reservations = [
        'окно ещё не началось' => Reservation::factory()->create(),
        'окно идёт' => reservationEndedAgo(-30),
        'окно закончилось 119 минут назад' => reservationEndedAgo($this->grace - 1),
        'окно закончилось 121 минуту назад' => reservationEndedAgo($this->grace + 1),
        'выдана' => Reservation::factory()->pickedUp()->create(),
        'отменена' => Reservation::factory()->cancelled()->create(),
        'no-show' => Reservation::factory()->noShow()->create(),
    ];

    $activeIds = Reservation::active()->pluck('id')->all();

    foreach ($reservations as $case => $reservation) {
        $reservation = $reservation->fresh('offer');

        expect($reservation->isActive())->toBe($expected[$case], "isActive: {$case}")
            ->and(in_array($reservation->id, $activeIds, true))->toBe($expected[$case], "active(): {$case}");
    }
});

test('просроченная бронь не занимает лимит активных броней', function () {
    $buyer = User::factory()->create();
    $max = config('foodrescue.reservation.max_active_reservations');

    for ($i = 0; $i < $max; $i++) {
        reservationEndedAgo($this->grace + 10, ['user_id' => $buyer->id]);
    }

    $reservation = app(ReserveOffer::class)->handle($buyer, Offer::factory()->create(), 1);

    expect($reservation->exists)->toBeTrue();
});

test('выдача внутри запаса после окна проходит', function () {
    $reservation = reservationEndedAgo($this->grace - 1, ['pickup_code' => '123456']);

    app(ConfirmPickup::class)->handle($reservation, '123456');

    expect($reservation->fresh()->status)->toBe(ReservationStatus::PickedUp);
});

test('после запаса выдать бронь нельзя', function () {
    $reservation = reservationEndedAgo($this->grace + 1, ['pickup_code' => '123456']);

    expect(fn () => app(ConfirmPickup::class)->handle($reservation, '123456'))
        ->toThrow(ValidationException::class, 'Срок выдачи этой брони истёк');

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Reserved)
        ->and($reservation->fresh()->commission_amount)->toBeNull();
});

test('«Выдача» не находит просроченную бронь', function () {
    $reservation = reservationEndedAgo($this->grace + 1, ['pickup_code' => '123456']);
    $this->actingAs(User::factory()->partner($reservation->offer->partner)->create());

    Livewire::test(Pickup::class)
        ->set('code', '123456')
        ->call('find')
        ->assertHasErrors(['code'])
        ->assertSet('foundIds', []);
});

test('телефон покупателя скрыт у просроченной брони', function () {
    $active = reservationEndedAgo($this->grace - 1);
    $stale = reservationEndedAgo($this->grace + 1);

    $staffOf = fn (Reservation $r) => User::factory()->partner($r->offer->partner)->create();

    expect($staffOf($active)->can('viewBuyerPhone', $active))->toBeTrue()
        ->and($staffOf($stale)->can('viewBuyerPhone', $stale))->toBeFalse();
});

test('в истории «Моих броней» просроченная бронь подписана «Не получено»', function () {
    $buyer = User::factory()->create();
    reservationEndedAgo($this->grace + 1, ['user_id' => $buyer->id, 'pickup_code' => '246802']);

    $this->actingAs($buyer)->get(route('reservations.index'))
        ->assertOk()
        ->assertSee('Активных броней нет')
        ->assertSee('Не получено')
        ->assertDontSee('246802');
});
