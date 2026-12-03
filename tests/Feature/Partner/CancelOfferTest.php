<?php

use App\Actions\Offers\CancelOffer;
use App\Enums\OfferStatus;
use App\Enums\ReservationStatus;
use App\Livewire\Partner\Today;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use Livewire\Livewire;

beforeEach(function () {
    $this->staff = User::factory()->partner()->create();
    $this->actingAs($this->staff);
});

test('партнёр снимает свой офер с продажи, брони остаются в силе', function () {
    $offer = Offer::factory()->for($this->staff->partner)->create();
    $reservation = Reservation::factory()->for($offer)->create();

    Livewire::test(Today::class)
        ->call('cancel', $offer->id)
        ->assertHasNoErrors();

    $offer->refresh();

    expect($offer->status)->toBe(OfferStatus::Cancelled)
        ->and($offer->cancelled_at)->not->toBeNull()
        ->and($reservation->refresh()->status)->toBe(ReservationStatus::Reserved);
});

test('распроданный офер тоже можно снять', function () {
    $offer = Offer::factory()->for($this->staff->partner)->soldOut()->create();

    app(CancelOffer::class)->handle($offer);

    expect($offer->refresh()->status)->toBe(OfferStatus::Cancelled);
});

test('чужой офер снять нельзя', function () {
    $foreign = Offer::factory()->create();

    Livewire::test(Today::class)
        ->call('cancel', $foreign->id)
        ->assertForbidden();

    expect($foreign->refresh()->status)->toBe(OfferStatus::Active);
});

test('офер с закончившимся окном или уже отменённый снять нельзя', function (string $state) {
    $offer = Offer::factory()->for($this->staff->partner)->{$state}()->create();
    $status = $offer->status;

    expectValidationError(fn () => app(CancelOffer::class)->handle($offer), 'offer');

    expect($offer->refresh()->status)->toBe($status);
})->with(['expired', 'cancelled']);

test('активный офер, у которого окно уже прошло, снять нельзя', function () {
    // Планировщик ещё не успел перевести офер в expired.
    $offer = Offer::factory()->for($this->staff->partner)->create([
        'pickup_start' => now()->subHours(3),
        'pickup_end' => now()->subMinute(),
    ]);

    expectValidationError(fn () => app(CancelOffer::class)->handle($offer), 'offer');
});
