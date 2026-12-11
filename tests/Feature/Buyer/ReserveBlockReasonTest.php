<?php

use App\Actions\Reservations\ReserveOffer;
use App\Enums\OfferStatus;
use App\Enums\ReserveBlockReason;
use App\Livewire\OfferShow;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Validation\ValidationException;
use Livewire\Livewire;

// Почему кнопка «Забронировать» неактивна: ReserveOffer::blockReason() — те же проверки,
// что у handle(). На каждую причину — тест страницы предложения.

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 15:00'));
    $this->offer = Offer::factory()->create();
});

function reasonFor(?User $user, Offer $offer): ?ReserveBlockReason
{
    return app(ReserveOffer::class)->blockReason($user, $offer->fresh('partner'));
}

test('покупатель может бронировать: причины нет, кнопка с суммой', function () {
    $buyer = User::factory()->create();

    expect(reasonFor($buyer, $this->offer))->toBeNull();

    $this->actingAs($buyer)->get(route('offers.show', $this->offer))
        ->assertSee('data-test="reserve-button"', escape: false)
        ->assertDontSee('data-test="reserve-blocked"', escape: false);
});

test('гость видит ссылку «Войти, чтобы забронировать», а не неактивную кнопку', function () {
    expect(reasonFor(null, $this->offer))->toBe(ReserveBlockReason::Guest);

    $this->get(route('offers.show', $this->offer))
        ->assertSee('data-test="login-to-reserve"', escape: false)
        ->assertSee('Войти, чтобы забронировать')
        ->assertSee('href="'.route('login').'"', escape: false)
        ->assertDontSee('data-test="reserve-disabled"', escape: false);

    // Нажатие запоминает страницу: после входа покупатель вернётся к предложению.
    Livewire::test(OfferShow::class, ['offer' => $this->offer])
        ->call('reserve')
        ->assertRedirect(route('login'));
    expect(session('url.intended'))->toBe(route('offers.show', $this->offer));
});

test('админ не бронирует', function () {
    $admin = User::factory()->admin()->create();

    expect(reasonFor($admin, $this->offer))->toBe(ReserveBlockReason::NotBuyer);
    $this->actingAs($admin)->get(route('offers.show', $this->offer))
        ->assertSee('Бронировать могут только покупатели.')
        ->assertSee('data-test="reserve-disabled"', escape: false);
});

test('сотрудник заведения бронирует чужое предложение', function () {
    $staff = User::factory()->partner()->create();

    expect(reasonFor($staff, $this->offer))->toBeNull();

    $this->actingAs($staff);
    Livewire::test(OfferShow::class, ['offer' => $this->offer])
        ->call('reserve')
        ->assertHasNoErrors()
        ->assertRedirect(route('reservations.index'));

    expect(Reservation::where('user_id', $staff->id)->count())->toBe(1);
});

test('своё предложение сотрудник заведения не бронирует: причина «своё заведение»', function () {
    $staff = User::factory()->partner($this->offer->partner)->create();

    expect(reasonFor($staff, $this->offer))->toBe(ReserveBlockReason::OwnPartner);
    $this->actingAs($staff)->get(route('offers.show', $this->offer))
        ->assertSee('Это предложение вашего заведения.')
        ->assertDontSee('data-test="reserve-button"', escape: false);
});

test('заблокированный покупатель', function () {
    $blocked = User::factory()->blocked()->create();

    expect(reasonFor($blocked, $this->offer))->toBe(ReserveBlockReason::Blocked);
    $this->actingAs($blocked)->get(route('offers.show', $this->offer))
        ->assertSee('Бронирование недоступно')
        ->assertSee('data-test="reserve-disabled"', escape: false);
});

test('уже есть бронь этого предложения', function () {
    $buyer = User::factory()->create();
    Reservation::factory()->for($this->offer)->for($buyer)->create();

    expect(reasonFor($buyer, $this->offer))->toBe(ReserveBlockReason::AlreadyReserved);
    $this->actingAs($buyer)->get(route('offers.show', $this->offer))
        ->assertSee('У вас уже есть бронь этого предложения.')
        ->assertSee(route('reservations.index'));
});

test('лимит активных броней', function () {
    $buyer = User::factory()->create();
    Reservation::factory()->for($buyer)->count(config('foodrescue.reservation.max_active_reservations'))->create();

    expect(reasonFor($buyer, $this->offer))->toBe(ReserveBlockReason::ActiveLimit);
    $this->actingAs($buyer)->get(route('offers.show', $this->offer))
        ->assertSee('Нельзя держать больше 3 активных броней одновременно.')
        ->assertSee('data-test="reserve-disabled"', escape: false);
});

test('распродано — и гостю тоже, без предложения войти', function () {
    $offer = Offer::factory()->soldOut()->create();

    expect(reasonFor(null, $offer))->toBe(ReserveBlockReason::SoldOut)
        ->and(reasonFor(User::factory()->create(), $offer))->toBe(ReserveBlockReason::SoldOut);
    $this->get(route('offers.show', $offer))
        ->assertSee('Распродано')
        ->assertDontSee('data-test="login-to-reserve"', escape: false);
});

test('продажа остановлена', function () {
    $offer = Offer::factory()->cancelled()->create();

    expect(reasonFor(User::factory()->create(), $offer))->toBe(ReserveBlockReason::SalesStopped);
    $this->get(route('offers.show', $offer))->assertSee('Продажа остановлена.');
});

test('окно выдачи закончилось', function () {
    $offer = Offer::factory()->create([
        'status' => OfferStatus::Active,
        'pickup_start' => now()->subHours(3),
        'pickup_end' => now()->subMinute(),
    ]);

    expect(reasonFor(User::factory()->create(), $offer))->toBe(ReserveBlockReason::WindowEnded);
    $this->get(route('offers.show', $offer))->assertSee('Окно выдачи закончилось.');
});

test('тексты ошибок handle() прежние, причина та же, что на странице', function () {
    $buyer = User::factory()->create();
    Reservation::factory()->for($this->offer)->for($buyer)->create();

    expectValidationError(fn () => app(ReserveOffer::class)->handle($buyer, $this->offer, 1), 'reservation');

    try {
        app(ReserveOffer::class)->handle($buyer, $this->offer, 1);
    } catch (ValidationException $e) {
        expect($e->errors()['reservation'])->toBe(['У вас уже есть бронь этого предложения.']);
    }

    $soldOut = Offer::factory()->soldOut()->create();
    try {
        app(ReserveOffer::class)->handle(User::factory()->create(), $soldOut, 1);
    } catch (ValidationException $e) {
        expect($e->errors()['reservation'])->toBe(['Это предложение уже нельзя забронировать.']);
    }
});

test('строки про выдачу и отмену на странице предложения', function () {
    // Окно 17:00–19:00, сейчас 15:00: выдача через 2 часа, отменить — до начала выдачи.
    $offer = Offer::factory()->create([
        'pickup_start' => CarbonImmutable::parse('2026-12-03 17:00'),
        'pickup_end' => CarbonImmutable::parse('2026-12-03 19:00'),
    ]);
    // Строка про отмену — под кнопкой брони, гостю вместо неё ссылка на вход.
    $this->actingAs(User::factory()->create());

    $this->get(route('offers.show', $offer))
        ->assertSee('Выдача начнётся через 2 часа')
        ->assertSee('Отменить можно до начала выдачи — до 17:00');

    // Окно уже идёт: выдача до 19:00, отменить — в первые 10 минут после брони.
    $this->travelTo(CarbonImmutable::parse('2026-12-03 17:30'));
    $this->get(route('offers.show', $offer))
        ->assertSee('Выдача идёт, до 19:00')
        ->assertSee('Отменить можно в первые 10 мин после брони — до 17:40');

    // За 5 минут до конца окна отмена обрезается концом окна.
    $this->travelTo(CarbonImmutable::parse('2026-12-03 18:55'));
    $this->get(route('offers.show', $offer))->assertSee('до 19:00');
});

test('«← Все предложения» возвращает проверенные фильтры ленты', function () {
    $this->get(route('offers.show', ['offer' => $this->offer, 'type' => 'bakery', 'sort' => 'evil']))
        ->assertSee(route('home', ['type' => 'bakery']));
});
