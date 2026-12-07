<?php

use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\ReserveOffer;
use App\Enums\CancelledBy;
use App\Enums\OfferStatus;
use App\Enums\ReservationStatus;
use App\Livewire\Buyer\MyReservations;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

// Правило 6: отмена брони покупателем.

beforeEach(function () {
    $this->buyer = User::factory()->create();
    $this->offer = Offer::factory()->create(['quantity_total' => 3, 'quantity_available' => 3]);
    $this->actingAs($this->buyer);
});

test('отмена возвращает количество и записывает время', function () {
    $reservation = app(ReserveOffer::class)->handle($this->buyer, $this->offer, 2);

    Livewire::test(MyReservations::class)
        ->call('cancel', $reservation->id)
        ->assertHasNoErrors();

    $reservation->refresh();

    expect($reservation->status)->toBe(ReservationStatus::Cancelled)
        ->and($reservation->cancelled_at)->not->toBeNull()
        ->and($reservation->cancelled_by)->toBe(CancelledBy::Buyer)
        ->and($reservation->reserved_at)->not->toBeNull()
        ->and($this->offer->refresh()->quantity_available)->toBe(3);
});

test('распроданный офер после отмены снова в продаже', function () {
    $reservation = app(ReserveOffer::class)->handle($this->buyer, $this->offer->fresh(), 2);
    app(ReserveOffer::class)->handle(User::factory()->create(), $this->offer->fresh(), 1);
    expect($this->offer->refresh()->status)->toBe(OfferStatus::SoldOut);

    app(CancelReservation::class)->handle($reservation);

    expect($this->offer->refresh())
        ->status->toBe(OfferStatus::Active)
        ->quantity_available->toBe(2);
});

test('офер, снятый партнёром, после отмены брони остаётся снятым', function () {
    $reservation = app(ReserveOffer::class)->handle($this->buyer, $this->offer, 1);
    $this->offer->refresh();
    $this->offer->status = OfferStatus::Cancelled;
    $this->offer->save();

    app(CancelReservation::class)->handle($reservation);

    expect($this->offer->refresh()->status)->toBe(OfferStatus::Cancelled);
});

test('окно отмены покупателем', function (int $startsIn, int $endsIn, int $reservedAgo, bool $allowed) {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 18:00'));
    // Одна штука уже забронирована: при отмене она вернётся в остаток.
    $offer = Offer::factory()->create([
        'quantity_total' => 3,
        'quantity_available' => 2,
        'pickup_start' => now()->addMinutes($startsIn),
        'pickup_end' => now()->addMinutes($endsIn),
    ]);
    $reservation = Reservation::factory()->for($offer)->for($this->buyer)->create([
        'reserved_at' => now()->subMinutes($reservedAgo),
    ]);

    if ($allowed) {
        app(CancelReservation::class)->handle($reservation);
    } else {
        expectValidationError(fn () => app(CancelReservation::class)->handle($reservation), 'reservation');
    }

    expect($reservation->refresh()->status)
        ->toBe($allowed ? ReservationStatus::Cancelled : ReservationStatus::Reserved);
})->with([
    'до начала окна, бронь давняя' => [30, 120, 300, true],
    'окно идёт, 9 минут после брони' => [-60, 60, 9, true],
    'окно идёт, ровно 10 минут после брони' => [-60, 60, 10, true],
    'окно идёт, 11 минут после брони' => [-60, 60, 11, false],
    'окно закончилось, хотя брони 5 минут' => [-120, -1, 5, false],
]);

test('выданную или уже отменённую бронь отменить нельзя', function (string $state) {
    $reservation = Reservation::factory()->for($this->offer)->for($this->buyer)->{$state}()->create();

    expectValidationError(fn () => app(CancelReservation::class)->handle($reservation), 'reservation');
})->with(['pickedUp', 'cancelled']);

test('чужую бронь отменить нельзя', function () {
    $foreign = Reservation::factory()->for($this->offer)->create();

    Livewire::test(MyReservations::class)
        ->call('cancel', $foreign->id)
        ->assertForbidden();

    expect($foreign->refresh()->status)->toBe(ReservationStatus::Reserved);
});
