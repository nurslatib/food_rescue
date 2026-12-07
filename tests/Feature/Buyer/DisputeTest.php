<?php

use App\Actions\Reservations\OpenDispute;
use App\Enums\DisputeReason;
use App\Enums\ReservationStatus;
use App\Livewire\Buyer\MyReservations;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

// Правило 9: спор после no-show.

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-05 12:00'));
    $this->buyer = User::factory()->create();
    $this->actingAs($this->buyer);
});

function noShowAgo(User $buyer, int $hours): Reservation
{
    return Reservation::factory()->for($buyer)->noShow()->create(['no_show_at' => now()->subHours($hours)]);
}

test('покупатель открывает спор кнопкой «Я забрал заказ»', function () {
    $reservation = noShowAgo($this->buyer, 2);
    $noShowAt = $reservation->no_show_at;

    Livewire::test(MyReservations::class)
        ->call('dispute', $reservation->id, DisputeReason::PickedUp->value)
        ->assertHasNoErrors();

    $reservation->refresh();

    expect($reservation->status)->toBe(ReservationStatus::Disputed)
        ->and($reservation->dispute_reason)->toBe(DisputeReason::PickedUp)
        ->and($reservation->disputed_at->equalTo(now()))->toBeTrue()
        // Отметка no-show остаётся как история, комиссия не начисляется.
        ->and($reservation->no_show_at->equalTo($noShowAt))->toBeTrue()
        ->and($reservation->commission_amount)->toBeNull();
});

test('окно спора — 48 часов после отметки no-show', function (int $hoursAgo, bool $allowed) {
    $reservation = noShowAgo($this->buyer, $hoursAgo);

    if ($allowed) {
        app(OpenDispute::class)->handle($reservation, DisputeReason::NotGiven);
    } else {
        expectValidationError(fn () => app(OpenDispute::class)->handle($reservation, DisputeReason::NotGiven), 'reservation');
    }

    expect($reservation->refresh()->status)
        ->toBe($allowed ? ReservationStatus::Disputed : ReservationStatus::NoShow);
})->with([
    '47 часов' => [47, true],
    '49 часов' => [49, false],
]);

test('спорить можно только по no-show', function (string $state) {
    $reservation = Reservation::factory()->for($this->buyer)->{$state}()->create();

    expectValidationError(fn () => app(OpenDispute::class)->handle($reservation, DisputeReason::PickedUp), 'reservation');
})->with(['pickedUp', 'cancelled']);

test('активную бронь оспорить нельзя', function () {
    $reservation = Reservation::factory()->for($this->buyer)->create();

    expectValidationError(fn () => app(OpenDispute::class)->handle($reservation, DisputeReason::PickedUp), 'reservation');
});

test('повторный спор невозможен', function () {
    $reservation = noShowAgo($this->buyer, 1);
    app(OpenDispute::class)->handle($reservation, DisputeReason::PickedUp);

    expectValidationError(fn () => app(OpenDispute::class)->handle($reservation, DisputeReason::NotGiven), 'reservation');

    expect($reservation->refresh()->dispute_reason)->toBe(DisputeReason::PickedUp);
});

test('чужую бронь оспорить нельзя: 403', function () {
    $foreign = noShowAgo(User::factory()->create(), 1);

    Livewire::test(MyReservations::class)
        ->call('dispute', $foreign->id, DisputeReason::PickedUp->value)
        ->assertForbidden();

    expect($foreign->refresh()->status)->toBe(ReservationStatus::NoShow);
});

test('неизвестная причина спора — 422', function () {
    $reservation = noShowAgo($this->buyer, 1);

    Livewire::test(MyReservations::class)
        ->call('dispute', $reservation->id, 'whatever')
        ->assertStatus(422);
});

test('кнопки спора видны только в окне 48 часов, после спора — пометка', function () {
    $fresh = noShowAgo($this->buyer, 1);
    $old = noShowAgo($this->buyer, 49);
    $disputed = noShowAgo($this->buyer, 1);
    app(OpenDispute::class)->handle($disputed, DisputeReason::NotGiven);

    $this->get(route('reservations.index'))
        ->assertSee('dispute-'.$fresh->id.'-picked_up')
        ->assertSee('dispute-'.$fresh->id.'-not_given')
        ->assertDontSee('dispute-'.$old->id.'-')
        ->assertSee('Спор открыт: «Заведение не выдало заказ». Разберёт администратор.');
});
