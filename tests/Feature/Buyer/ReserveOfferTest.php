<?php

use App\Actions\Reservations\ReserveOffer;
use App\Enums\OfferStatus;
use App\Enums\ReservationStatus;
use App\Livewire\OfferShow;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;
use Livewire\Livewire;

// Правило 5: бронирование.

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 15:00'));
    $this->buyer = User::factory()->create();
    $this->offer = Offer::factory()->create([
        'price' => 15000,
        'quantity_total' => 5,
        'quantity_available' => 5,
    ]);
});

function reserve(User $user, Offer $offer, int $quantity = 1): Reservation
{
    return app(ReserveOffer::class)->handle($user, $offer, $quantity);
}

test('успешная бронь: остаток уменьшается, код из 6 цифр, цены записаны', function () {
    $reservation = reserve($this->buyer, $this->offer, 2);

    expect($reservation->status)->toBe(ReservationStatus::Reserved)
        ->and($reservation->pickup_code)->toMatch('/^\d{6}$/')
        ->and($reservation->unit_price)->toBe(15000)
        ->and($reservation->total_price)->toBe(30000)
        ->and($reservation->commission_amount)->toBeNull()
        ->and($reservation->reserved_at->equalTo(now()))->toBeTrue()
        ->and($this->offer->refresh()->quantity_available)->toBe(3);
});

test('бронь идёт под блокировкой строки офера', function () {
    $queries = [];
    DB::listen(function ($query) use (&$queries) {
        $queries[] = $query->sql;
    });

    reserve($this->buyer, $this->offer);

    expect(collect($queries)->contains(fn (string $sql) => str_starts_with($sql, 'select * from "offers"') && str_ends_with($sql, 'for update')))
        ->toBeTrue();
});

test('последняя штука: офер становится sold_out', function () {
    // Total и остаток меняем вместе: CHECK в базе не даст остатку быть больше total.
    $this->offer->quantity_total = 2;
    $this->offer->quantity_available = 2;
    $this->offer->save();

    reserve($this->buyer, $this->offer, 2);

    expect($this->offer->refresh())
        ->quantity_available->toBe(0)
        ->status->toBe(OfferStatus::SoldOut);
});

test('остаток не уходит в минус', function () {
    $this->offer->quantity_available = 1;
    $this->offer->save();

    expectValidationError(fn () => reserve($this->buyer, $this->offer, 2), 'quantity');

    reserve($this->buyer, $this->offer, 1);
    expectValidationError(fn () => reserve(User::factory()->create(), $this->offer->refresh(), 1), 'reservation');

    expect($this->offer->refresh()->quantity_available)->toBe(0);
});

test('база сама не даёт записать отрицательный остаток', function () {
    expect(fn () => DB::table('offers')->where('id', $this->offer->id)->update(['quantity_available' => -1]))
        ->toThrow(QueryException::class);
});

test('больше 2 штук в одной брони нельзя', function (int $quantity) {
    expectValidationError(fn () => reserve($this->buyer, $this->offer, $quantity), 'quantity');

    expect(Reservation::count())->toBe(0);
})->with([0, 3]);

test('больше 3 активных броней нельзя', function () {
    foreach (range(1, 3) as $i) {
        reserve($this->buyer, Offer::factory()->create());
    }

    expectValidationError(fn () => reserve($this->buyer, $this->offer), 'reservation');
});

test('отменённые и выданные брони в лимит не входят', function () {
    Reservation::factory()->for($this->buyer)->cancelled()->count(2)->create();
    Reservation::factory()->for($this->buyer)->pickedUp()->count(2)->create();

    expect(reserve($this->buyer, $this->offer)->exists)->toBeTrue();
});

test('второй активной брони того же офера быть не может', function () {
    reserve($this->buyer, $this->offer);

    expectValidationError(fn () => reserve($this->buyer, $this->offer), 'reservation');
});

test('заблокированный покупатель бронировать не может', function () {
    $blocked = User::factory()->blocked()->create();

    expectValidationError(fn () => reserve($blocked, $this->offer), 'reservation');
});

test('блокировка в прошлом не мешает', function () {
    $this->buyer->blocked_until = now()->subMinute();
    $this->buyer->blocked_at = now()->subDays(14);
    $this->buyer->save();

    expect(reserve($this->buyer, $this->offer)->exists)->toBeTrue();
});

test('недоступный офер забронировать нельзя', function (string $state) {
    $offer = Offer::factory()->{$state}()->create();

    expectValidationError(fn () => reserve($this->buyer, $offer), 'reservation');
})->with(['soldOut', 'expired', 'cancelled']);

test('активный офер с закончившимся окном забронировать нельзя', function () {
    $offer = Offer::factory()->create(['pickup_start' => now()->subHours(2), 'pickup_end' => now()->subMinute()]);

    expectValidationError(fn () => reserve($this->buyer, $offer), 'reservation');
});

test('офер приостановленного заведения забронировать нельзя', function () {
    $offer = Offer::factory()->for(Partner::factory()->suspended())->create();

    expectValidationError(fn () => reserve($this->buyer, $offer), 'reservation');
});

test('товар с истёкшим сроком забронировать нельзя', function () {
    // Такой офер мог остаться активным, если планировщик ещё не отработал.
    $offer = Offer::factory()->item()->create(['best_before' => today()->subDay()]);

    expectValidationError(fn () => reserve($this->buyer, $offer), 'reservation');
});

test('коды броней одного офера не повторяются', function () {
    $codes = collect(range(1, 5))->map(fn () => reserve(User::factory()->create(), $this->offer)->pickup_code);

    expect($codes->unique())->toHaveCount(5);
});

test('бронирование с карточки ведёт в «Мои брони»', function () {
    $this->actingAs($this->buyer);

    Livewire::test(OfferShow::class, ['offer' => $this->offer])
        ->set('quantity', 2)
        ->call('reserve')
        ->assertHasNoErrors()
        ->assertRedirect(route('reservations.index'));

    expect($this->buyer->reservations()->sole()->quantity)->toBe(2);
});

test('гостя кнопка брони отправляет на вход', function () {
    Livewire::test(OfferShow::class, ['offer' => $this->offer])
        ->call('reserve')
        ->assertRedirect(route('login'));

    expect(session('url.intended'))->toBe(route('offers.show', $this->offer))
        ->and(Reservation::count())->toBe(0);
});

test('админ бронировать не может', function () {
    $this->actingAs(User::factory()->admin()->create());

    Livewire::test(OfferShow::class, ['offer' => $this->offer])
        ->call('reserve')
        ->assertForbidden();

    expect(Reservation::count())->toBe(0);
});

test('сотрудник заведения бронирует чужой офер как покупатель', function () {
    $staff = User::factory()->partner()->create();
    $this->actingAs($staff);

    Livewire::test(OfferShow::class, ['offer' => $this->offer])
        ->call('reserve')
        ->assertHasNoErrors()
        ->assertRedirect(route('reservations.index'));

    expect($staff->reservations()->sole()->offer_id)->toBe($this->offer->id);
});

test('сотрудник заведения не может забронировать офер своего заведения', function () {
    $this->actingAs(User::factory()->partner($this->offer->partner)->create());

    Livewire::test(OfferShow::class, ['offer' => $this->offer])
        ->assertSee('Это предложение вашего заведения.')
        ->assertDontSee('reserve-button')
        ->call('reserve')
        ->assertForbidden();

    expect(Reservation::count())->toBe(0);
});

test('после лимита попыток бронирование блокируется', function () {
    $this->actingAs($this->buyer);
    $limit = config('foodrescue.rate_limits.reserve');
    $component = Livewire::test(OfferShow::class, ['offer' => $this->offer]);

    // Неудачные попытки (3 штуки) тоже считаются.
    for ($i = 0; $i < $limit; $i++) {
        $component->set('quantity', 3)->call('reserve');
    }

    $component->set('quantity', 1)
        ->call('reserve')
        ->assertHasErrors(['reservation'])
        ->assertSee('Слишком много попыток');

    expect(Reservation::count())->toBe(0);
});
