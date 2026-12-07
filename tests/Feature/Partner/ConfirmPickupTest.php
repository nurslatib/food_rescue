<?php

use App\Actions\Reservations\ConfirmPickup;
use App\Enums\PartnerStatus;
use App\Enums\ReservationStatus;
use App\Livewire\Partner\Pickup;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->staff = User::factory()->partner()->create();
    $this->offer = Offer::factory()->for($this->staff->partner)->create(['price' => 15000]);
    $this->reservation = Reservation::factory()->for($this->offer)->create([
        'quantity' => 2,
        'pickup_code' => '123456',
    ]);
    $this->actingAs($this->staff);
});

test('верный код: бронь выдана, время и комиссия записаны', function () {
    Livewire::test(Pickup::class)
        ->set('code', '123 456')
        ->call('find')
        ->assertHasNoErrors()
        ->assertSet('foundIds', [$this->reservation->id])
        ->assertSee($this->reservation->user->name)
        ->call('confirm', $this->reservation->id)
        ->assertHasNoErrors()
        ->assertSet('code', '')
        ->assertSee('Выдано');

    $this->reservation->refresh();

    // 2 × 150 сом = 300 сом, 12% = 36 сом.
    expect($this->reservation->status)->toBe(ReservationStatus::PickedUp)
        ->and($this->reservation->picked_up_at)->not->toBeNull()
        ->and($this->reservation->commission_amount)->toBe(3600);
});

test('неверный код: бронь не найдена', function () {
    Livewire::test(Pickup::class)
        ->set('code', '654321')
        ->call('find')
        ->assertHasErrors(['code'])
        ->assertSet('foundIds', []);
});

test('код должен состоять из 6 цифр', function () {
    Livewire::test(Pickup::class)
        ->set('code', '12345')
        ->call('find')
        ->assertHasErrors(['code' => 'digits']);
});

test('код выданной, отменённой и пропущенной брони не находится', function (string $state) {
    $this->reservation->delete();
    Reservation::factory()->for($this->offer)->{$state}()->create(['pickup_code' => '123456']);

    Livewire::test(Pickup::class)
        ->set('code', '123456')
        ->call('find')
        ->assertHasErrors(['code']);
})->with(['pickedUp', 'cancelled', 'noShow']);

test('код брони чужого заведения не находится', function () {
    Reservation::factory()->create(['pickup_code' => '777777']);

    Livewire::test(Pickup::class)
        ->set('code', '777777')
        ->call('find')
        ->assertHasErrors(['code']);
});

test('подтвердить бронь чужого заведения нельзя: 403', function () {
    $foreign = Reservation::factory()->create(['pickup_code' => '777777']);

    Livewire::test(Pickup::class)
        ->set('code', '777777')
        ->call('confirm', $foreign->id)
        ->assertForbidden();

    expect($foreign->refresh()->status)->toBe(ReservationStatus::Reserved);
});

test('подтвердить можно только найденную по коду бронь', function () {
    Livewire::test(Pickup::class)
        ->set('code', '123456')
        ->call('confirm', $this->reservation->id)
        ->assertStatus(404);

    expect($this->reservation->refresh()->status)->toBe(ReservationStatus::Reserved);
});

test('если код совпал у двух оферов заведения, показываются обе брони с именем, офером и окном', function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 15:00'));
    $this->reservation->offer->update(['pickup_start' => now()->addHour(), 'pickup_end' => now()->addHours(3)]);
    // Завтрашний офер: у окна должна быть дата, иначе брони не различить.
    $other = Reservation::factory()
        ->for(Offer::factory()->for($this->staff->partner)->create([
            'title' => 'Завтрашний бокс',
            'pickup_start' => now()->addDay()->setTime(9, 0),
            'pickup_end' => now()->addDay()->setTime(11, 0),
        ]))
        ->for(User::factory()->state(['name' => 'Бакыт']))
        ->create(['pickup_code' => '123456']);

    Livewire::test(Pickup::class)
        ->set('code', '123456')
        ->call('find')
        ->assertSet('foundIds', [$this->reservation->id, $other->id])
        ->assertSee('несколько броней')
        ->assertSee($this->reservation->user->name)
        ->assertSee($this->reservation->offer->title)
        ->assertSee('16:00–18:00')
        ->assertSee('Бакыт')
        ->assertSee('Завтрашний бокс')
        ->assertSee('4 декабря')
        ->assertSee('09:00–11:00')
        ->call('confirm', $other->id);

    expect($other->refresh()->status)->toBe(ReservationStatus::PickedUp)
        ->and($this->reservation->refresh()->status)->toBe(ReservationStatus::Reserved);
});

test('после лимита попыток ввод кода блокируется', function () {
    $limit = config('foodrescue.rate_limits.pickup_code');
    $component = Livewire::test(Pickup::class);

    for ($i = 0; $i < $limit; $i++) {
        $component->set('code', '000000')->call('find');
    }

    // Даже верный код теперь не проверяется.
    $component->set('code', '123456')
        ->call('find')
        ->assertHasErrors(['code'])
        ->assertSee('Слишком много попыток')
        ->assertSet('foundIds', []);
});

test('приостановленное заведение может выдать уже забронированное', function () {
    $this->staff->partner->status = PartnerStatus::Suspended;
    $this->staff->partner->suspended_at = now();
    $this->staff->partner->save();

    Livewire::test(Pickup::class)
        ->set('code', '123456')
        ->call('find')
        ->call('confirm', $this->reservation->id)
        ->assertHasNoErrors();

    expect($this->reservation->refresh()->status)->toBe(ReservationStatus::PickedUp);
});

test('Action: повторно выдать ту же бронь нельзя', function () {
    $action = app(ConfirmPickup::class);
    $action->handle($this->reservation, '123456');
    $pickedUpAt = $this->reservation->refresh()->picked_up_at;

    expectValidationError(fn () => $action->handle($this->reservation, '123456'), 'code');

    expect($this->reservation->refresh()->picked_up_at->equalTo($pickedUpAt))->toBeTrue();
});

test('Action: неверный код не выдаёт бронь', function () {
    expectValidationError(fn () => app(ConfirmPickup::class)->handle($this->reservation, '000000'), 'code');

    expect($this->reservation->refresh()->status)->toBe(ReservationStatus::Reserved);
});

test('комиссия берётся по ставке заведения', function () {
    $partner = Partner::factory()->create();
    $partner->commission_rate_bp = 1000;
    $partner->save();

    $reservation = Reservation::factory()
        ->for(Offer::factory()->for($partner)->state(['price' => 20000]))
        ->create(['pickup_code' => '111111']);

    app(ConfirmPickup::class)->handle($reservation, '111111');

    expect($reservation->refresh()->commission_amount)->toBe(2000);
});

test('комиссия округляется до тыйына: половина — вверх', function (int $total, int $bp, int $expected) {
    expect(ConfirmPickup::commission($total, $bp))->toBe($expected);
})->with([
    'ровно' => [30000, 1200, 3600],
    '1234,4 → вниз' => [12344, 1000, 1234],
    '1234,5 → вверх' => [12345, 1000, 1235],
    'ноль' => [0, 1200, 0],
]);

test('комиссия не меньше min_commission из конфига', function () {
    config(['foodrescue.commission.min_commission' => 500]);

    // 12% от 10 сом = 1,20 сом, но минимум — 5 сом.
    expect(ConfirmPickup::commission(1000, 1200))->toBe(500)
        ->and(ConfirmPickup::commission(30000, 1200))->toBe(3600);
});
