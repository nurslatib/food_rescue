<?php

use App\Actions\Reservations\CancelReservationByPartner;
use App\Actions\Reservations\ResolveDispute;
use App\Enums\CancelledBy;
use App\Enums\CancelReasonCode;
use App\Enums\DisputeOutcome;
use App\Enums\DisputeReason;
use App\Enums\ReservationStatus;
use App\Livewire\Admin\Disputes;
use App\Livewire\Partner\Today;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

// Правило 9: спор разбирает админ.

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 12:00'));
    $this->admin = User::factory()->admin()->create();

    // Вчерашний офер 19:00–21:00, ставка 10%, бронь на 2 × 150 сом.
    $partner = Partner::factory()->create(['commission_rate_bp' => 1000]);
    $this->offer = Offer::factory()->for($partner)->expired()->create([
        'original_price' => 30000,
        'price' => 15000,
        'quantity_total' => 2,
        'quantity_available' => 0,
        'pickup_start' => '2026-12-07 19:00',
        'pickup_end' => '2026-12-07 21:00',
    ]);
    $this->reservation = Reservation::factory()->for($this->offer)->disputed(DisputeReason::PickedUp)->create([
        'quantity' => 2,
        'no_show_at' => '2026-12-07 23:00',
        'disputed_at' => '2026-12-08 09:00',
    ]);
});

test('«выдано»: picked_up, picked_up_at = конец окна, комиссия по ставке заведения', function () {
    app(ResolveDispute::class)->handle($this->reservation, DisputeOutcome::PickedUp, $this->admin);

    $reservation = $this->reservation->fresh();

    // 30 000 тыйын × 10% = 3 000 тыйын.
    expect($reservation->status)->toBe(ReservationStatus::PickedUp)
        ->and($reservation->picked_up_at->equalTo($this->offer->pickup_end))->toBeTrue()
        ->and($reservation->commission_amount)->toBe(3000)
        ->and($reservation->dispute_resolved_at->equalTo(now()))->toBeTrue()
        ->and($reservation->dispute_resolved_by)->toBe($this->admin->id)
        // История спора и неявки остаётся.
        ->and($reservation->no_show_at)->not->toBeNull()
        ->and($reservation->disputed_at)->not->toBeNull()
        ->and($reservation->dispute_reason)->toBe(DisputeReason::PickedUp);
});

test('«не получено»: бронь снова no_show, no_show_at прежний, комиссии нет', function () {
    app(ResolveDispute::class)->handle($this->reservation, DisputeOutcome::NoShow, $this->admin);

    $reservation = $this->reservation->fresh();

    expect($reservation->status)->toBe(ReservationStatus::NoShow)
        ->and($reservation->no_show_at->equalTo(CarbonImmutable::parse('2026-12-07 23:00')))->toBeTrue()
        ->and($reservation->commission_amount)->toBeNull()
        ->and($reservation->dispute_resolved_by)->toBe($this->admin->id);
});

test('после разбора «не получено» второй спор открыть нельзя', function () {
    app(ResolveDispute::class)->handle($this->reservation, DisputeOutcome::NoShow, $this->admin);

    // Окно спора (48 ч от no_show_at) ещё идёт, но спор по брони — один.
    expect($this->reservation->fresh()->canDispute())->toBeFalse();
});

test('«заведение не выдало»: cancelled по вине заведения с причиной not_given, cancelled_at = конец окна', function () {
    app(ResolveDispute::class)->handle($this->reservation, DisputeOutcome::NotGiven, $this->admin);

    $reservation = $this->reservation->fresh();

    expect($reservation->status)->toBe(ReservationStatus::Cancelled)
        ->and($reservation->cancelled_by)->toBe(CancelledBy::Partner)
        ->and($reservation->cancel_reason_code)->toBe(CancelReasonCode::NotGiven)
        // Время события, а не решения: решение — в dispute_resolved_at.
        ->and($reservation->cancelled_at->equalTo($this->offer->pickup_end))->toBeTrue()
        ->and($reservation->dispute_resolved_at->equalTo(now()))->toBeTrue()
        ->and($reservation->commission_amount)->toBeNull()
        ->and($this->offer->fresh()->quantity_available)->toBe(0);
});

test('разобранный спор второй раз не разобрать', function () {
    app(ResolveDispute::class)->handle($this->reservation, DisputeOutcome::NoShow, $this->admin);

    expectValidationError(
        fn () => app(ResolveDispute::class)->handle($this->reservation, DisputeOutcome::PickedUp, $this->admin),
        'reservation',
    );

    expect($this->reservation->fresh()->status)->toBe(ReservationStatus::NoShow);
});

test('бронь не в споре разобрать нельзя', function (string $state) {
    $reservation = Reservation::factory()->for($this->offer)->{$state}()->create();

    expectValidationError(
        fn () => app(ResolveDispute::class)->handle($reservation, DisputeOutcome::PickedUp, $this->admin),
        'reservation',
    );
})->with(['noShow', 'pickedUp', 'cancelled']);

test('админ разбирает спор на экране, покупатель видит итог', function () {
    $this->actingAs($this->admin)->get(route('admin.disputes'))
        ->assertOk()
        ->assertSee($this->offer->title)
        ->assertSee($this->reservation->user->name);

    Livewire::actingAs($this->admin)->test(Disputes::class)
        ->call('resolve', $this->reservation->id, DisputeOutcome::NotGiven->value)
        ->assertHasNoErrors()
        ->assertDontSee('data-test="dispute-'.$this->reservation->id.'"', escape: false);

    $this->actingAs($this->reservation->user)->get(route('reservations.index'))
        ->assertSee('Спор разобран администратором')
        ->assertSee('Отменено заведением: Заказ не выдан');
});

test('разбирать споры может только админ', function () {
    $buyer = $this->reservation->user;
    $staff = User::factory()->partner($this->offer->partner)->create();

    foreach ([$buyer, $staff] as $user) {
        $this->actingAs($user)->get(route('admin.disputes'))->assertForbidden();
        Livewire::actingAs($user)->test(Disputes::class)->assertForbidden();
    }

    expect($this->reservation->fresh()->status)->toBe(ReservationStatus::Disputed);
});

test('заведение не может выбрать причину «Заказ не выдан»', function () {
    $staff = User::factory()->partner()->create();
    $reservation = Reservation::factory()->for(Offer::factory()->for($staff->partner))->create();

    expectValidationError(
        fn () => app(CancelReservationByPartner::class)->handle($reservation, CancelReasonCode::NotGiven),
        'reasonCode',
    );

    Livewire::actingAs($staff)->test(Today::class)
        ->call('startCancel', $reservation->id)
        ->assertDontSee('Заказ не выдан')
        ->set('reasonCode', CancelReasonCode::NotGiven->value)
        ->call('cancelReservation')
        ->assertHasErrors(['reasonCode']);

    expect($reservation->fresh()->status)->toBe(ReservationStatus::Reserved);
});
