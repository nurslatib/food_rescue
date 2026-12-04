<?php

use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\ReserveOffer;
use App\Enums\OfferStatus;
use App\Enums\ReservationStatus;
use App\Livewire\Buyer\MyReservations;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use Livewire\Livewire;

// Правило 5: отмена брони покупателем.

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

test('после начала окна выдачи отменить нельзя', function () {
    $offer = Offer::factory()->create(['pickup_start' => now()->subMinute(), 'pickup_end' => now()->addHour()]);
    $reservation = Reservation::factory()->for($offer)->for($this->buyer)->create();

    expectValidationError(fn () => app(CancelReservation::class)->handle($reservation), 'reservation');

    expect($reservation->refresh()->status)->toBe(ReservationStatus::Reserved);
});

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
