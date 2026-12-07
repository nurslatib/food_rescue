<?php

use App\Actions\Offers\StopOfferSales;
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

test('партнёр останавливает продажу своего офера, брони остаются в силе', function () {
    $offer = Offer::factory()->for($this->staff->partner)->create();
    $reservation = Reservation::factory()->for($offer)->create();

    Livewire::test(Today::class)
        ->call('stopSales', $offer->id)
        ->assertHasNoErrors();

    $offer->refresh();

    expect($offer->status)->toBe(OfferStatus::Cancelled)
        ->and($offer->cancelled_at)->not->toBeNull()
        ->and($reservation->refresh()->status)->toBe(ReservationStatus::Reserved);
});

test('у распроданного офера продажу не остановить: sold_out — финальный статус', function () {
    $offer = Offer::factory()->for($this->staff->partner)->soldOut()->create();

    expectValidationError(fn () => app(StopOfferSales::class)->handle($offer), 'offer');

    expect($offer->refresh()->status)->toBe(OfferStatus::SoldOut)
        ->and($offer->cancelled_at)->toBeNull();
});

test('у распроданного офера кнопки «Остановить продажу» нет, у активного — есть', function () {
    $soldOut = Offer::factory()->for($this->staff->partner)->soldOut()->create();
    $active = Offer::factory()->for($this->staff->partner)->create();

    $this->get(route('partner.today'))
        ->assertOk()
        ->assertDontSee('data-test="stop-sales-'.$soldOut->id.'"', escape: false)
        ->assertSee('data-test="stop-sales-'.$active->id.'"', escape: false);
});

test('остановить продажу чужого офера нельзя', function () {
    $foreign = Offer::factory()->create();

    Livewire::test(Today::class)
        ->call('stopSales', $foreign->id)
        ->assertForbidden();

    expect($foreign->refresh()->status)->toBe(OfferStatus::Active);
});

test('у офера с закончившимся окном или уже остановленного продажу не остановить', function (string $state) {
    $offer = Offer::factory()->for($this->staff->partner)->{$state}()->create();
    $status = $offer->status;

    expectValidationError(fn () => app(StopOfferSales::class)->handle($offer), 'offer');

    expect($offer->refresh()->status)->toBe($status);
})->with(['expired', 'cancelled']);

test('у активного офера с прошедшим окном продажу не остановить', function () {
    // Планировщик ещё не успел перевести офер в expired.
    $offer = Offer::factory()->for($this->staff->partner)->create([
        'pickup_start' => now()->subHours(3),
        'pickup_end' => now()->subMinute(),
    ]);

    expectValidationError(fn () => app(StopOfferSales::class)->handle($offer), 'offer');
});

test('предупреждение считает только активные брони', function () {
    $offer = Offer::factory()->for($this->staff->partner)->create(['quantity_total' => 10, 'quantity_available' => 10]);
    Reservation::factory()->for($offer)->count(2)->create();
    Reservation::factory()->for($offer)->pickedUp()->create();
    Reservation::factory()->for($offer)->cancelled()->create();

    $this->get(route('partner.today'))
        ->assertOk()
        ->assertSee('Активных броней: 2. После остановки продажи они остаются в силе')
        ->assertSee('Остановить продажу');
});

test('без активных броней предупреждения нет', function () {
    $offer = Offer::factory()->for($this->staff->partner)->create();

    $this->get(route('partner.today'))
        ->assertOk()
        ->assertDontSee('stop-sales-warning-'.$offer->id)
        ->assertSee('Остановить продажу');
});
