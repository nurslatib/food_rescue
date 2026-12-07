<?php

use App\Actions\Reservations\CancelReservationByPartner;
use App\Enums\CancelledBy;
use App\Enums\CancelReasonCode;
use App\Enums\OfferStatus;
use App\Enums\ReservationStatus;
use App\Livewire\Partner\Today;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

// Правило 6: отмена брони заведением — причина обязательна,
// количество в офер не возвращается, покупателю без последствий.

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 15:00'));
    $this->staff = User::factory()->partner()->create();
    $this->offer = Offer::factory()->for($this->staff->partner)->create(['quantity_total' => 3, 'quantity_available' => 1]);
    $this->reservation = Reservation::factory()->for($this->offer)->create(['quantity' => 2]);
    $this->actingAs($this->staff);
});

test('заведение отменяет бронь с причиной из списка', function () {
    Livewire::test(Today::class)
        ->call('startCancel', $this->reservation->id)
        ->assertSet('cancellingId', $this->reservation->id)
        ->set('reasonCode', CancelReasonCode::SoldOut->value)
        ->call('cancelReservation')
        ->assertHasNoErrors();

    $this->reservation->refresh();

    expect($this->reservation->status)->toBe(ReservationStatus::Cancelled)
        ->and($this->reservation->cancelled_at)->not->toBeNull()
        ->and($this->reservation->cancelled_by)->toBe(CancelledBy::Partner)
        ->and($this->reservation->cancel_reason_code)->toBe(CancelReasonCode::SoldOut)
        ->and($this->reservation->cancel_reason)->toBeNull();
});

test('количество в офер не возвращается, статус офера не меняется', function () {
    // Остаток и статус не входят в $fillable — выставляем напрямую.
    $this->offer->forceFill(['quantity_available' => 0, 'status' => OfferStatus::SoldOut])->save();

    app(CancelReservationByPartner::class)->handle($this->reservation, CancelReasonCode::SoldOut);

    expect($this->offer->refresh())
        ->quantity_available->toBe(0)
        ->status->toBe(OfferStatus::SoldOut);
});

test('причина обязательна', function () {
    Livewire::test(Today::class)
        ->call('startCancel', $this->reservation->id)
        ->call('cancelReservation')
        ->assertHasErrors(['reasonCode' => 'required']);

    expect($this->reservation->refresh()->status)->toBe(ReservationStatus::Reserved);
});

test('для «Другое» нужен свой текст до 200 символов', function () {
    Livewire::test(Today::class)
        ->call('startCancel', $this->reservation->id)
        ->set('reasonCode', CancelReasonCode::Other->value)
        ->call('cancelReservation')
        ->assertHasErrors(['reasonText' => 'required_if'])
        ->set('reasonText', str_repeat('а', 201))
        ->call('cancelReservation')
        ->assertHasErrors(['reasonText' => 'max'])
        ->set('reasonText', 'Сломалась печь')
        ->call('cancelReservation')
        ->assertHasNoErrors();

    expect($this->reservation->refresh())
        ->cancel_reason_code->toBe(CancelReasonCode::Other)
        ->cancel_reason->toBe('Сломалась печь');
});

test('Action тоже не принимает «Другое» без текста', function () {
    expectValidationError(
        fn () => app(CancelReservationByPartner::class)->handle($this->reservation, CancelReasonCode::Other, '   '),
        'reasonText',
    );
});

test('чужую бронь отменить нельзя: 403', function () {
    $foreign = Reservation::factory()->create();

    Livewire::test(Today::class)
        ->call('startCancel', $foreign->id)
        ->assertForbidden();

    expect($foreign->refresh()->status)->toBe(ReservationStatus::Reserved);
});

test('неактивную бронь отменить нельзя', function (Closure $makeInactive) {
    $reservation = $makeInactive($this->offer);

    expectValidationError(
        fn () => app(CancelReservationByPartner::class)->handle($reservation, CancelReasonCode::SoldOut),
        'reservation',
    );

    expect($reservation->refresh()->cancelled_by)->not->toBe(CancelledBy::Partner);
})->with([
    'выдана' => fn (Offer $offer) => Reservation::factory()->for($offer)->pickedUp()->create(),
    'отменена покупателем' => fn (Offer $offer) => Reservation::factory()->for($offer)->cancelled()->create(),
    'no-show' => fn (Offer $offer) => Reservation::factory()->for($offer)->noShow()->create(),
    'reserved, но срок выдачи прошёл' => fn (Offer $offer) => Reservation::factory()
        ->for(Offer::factory()->for($offer->partner)->create([
            'pickup_start' => now()->subHours(5),
            'pickup_end' => now()->subMinutes(config('foodrescue.reservation.no_show_grace_minutes') + 1),
        ]))
        ->create(),
]);

test('кнопка отмены есть только у активных броней', function () {
    $picked = Reservation::factory()->for($this->offer)->pickedUp()->create();

    $this->get(route('partner.today'))
        ->assertSee('cancel-reservation-'.$this->reservation->id)
        ->assertDontSee('cancel-reservation-'.$picked->id);
});

test('покупатель видит причину на своём языке и не получает блокировку', function (string $locale, string $text) {
    $buyer = $this->reservation->user;
    app(CancelReservationByPartner::class)->handle($this->reservation, CancelReasonCode::ClosingEarly);

    $buyer->update(['locale' => $locale]);

    $this->actingAs($buyer->fresh())->get(route('reservations.index'))
        ->assertOk()
        ->assertSee($text);

    expect($buyer->fresh()->blocked_until)->toBeNull();
})->with([
    'ru' => ['ru', 'Отменено заведением: Закрываемся раньше'],
    'ky' => ['ky', 'Мекеме жокко чыгарды: Эртерээк жабылабыз'],
]);

test('покупатель видит свой текст причины «Другое»', function () {
    app(CancelReservationByPartner::class)->handle($this->reservation, CancelReasonCode::Other, 'Сломалась печь');

    $this->actingAs($this->reservation->user)->get(route('reservations.index'))
        ->assertSee('Отменено заведением: Сломалась печь');
});
