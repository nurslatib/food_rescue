<?php

use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;

/**
 * Подпись окна выдачи — Offer::pickupWindowLabel(), одна для ленты, страницы
 * предложения и «Моих броней». Главное — окна через полночь.
 */
function windowOffer(string $start, string $end): Offer
{
    return Offer::factory()->create(['pickup_start' => $start, 'pickup_end' => $end]);
}

test('подпись окна', function (string $now, string $start, string $end, string $label) {
    $offer = windowOffer($start, $end);
    $this->travelTo(CarbonImmutable::parse($now));

    expect($offer->fresh()->pickupWindowLabel())->toBe($label);
})->with([
    'окно сегодня, ещё не началось' => ['2026-12-13 10:00', '2026-12-13 19:00', '2026-12-13 21:00', 'Сегодня 19:00–21:00'],
    'окно завтра' => ['2026-12-13 10:00', '2026-12-14 09:00', '2026-12-14 10:00', 'Завтра 09:00–10:00'],
    'окно идёт и кончается сегодня' => ['2026-12-13 20:00', '2026-12-13 19:00', '2026-12-13 21:00', 'Сейчас · до 21:00'],
    'через полночь, ещё не началось — обе даты' => ['2026-12-13 10:00', '2026-12-13 17:11', '2026-12-14 17:11', '13 дек 17:11 – 14 дек 17:11'],
    'через полночь, идёт до вечера' => ['2026-12-13 20:00', '2026-12-13 17:11', '2026-12-14 17:11', 'Сейчас · до 17:11 завтра'],
    'через полночь, идёт до 00:30' => ['2026-12-13 23:50', '2026-12-13 22:00', '2026-12-14 00:30', 'Сейчас · до 00:30 завтра'],
    'после полуночи окно, начатое вчера, кончается сегодня' => ['2026-12-14 00:10', '2026-12-13 22:00', '2026-12-14 02:00', 'Сейчас · до 02:00'],
    'ровно в конце окна оно уже не идёт' => ['2026-12-14 17:11', '2026-12-13 17:11', '2026-12-14 17:11', '13 дек 17:11 – 14 дек 17:11'],
]);

test('на кыргызском «завтра» стоит на месте по грамматике', function () {
    $offer = windowOffer('2026-12-13 17:11', '2026-12-14 17:11');
    $this->travelTo(CarbonImmutable::parse('2026-12-13 20:00'));
    app()->setLocale('ky');

    expect($offer->fresh()->pickupWindowLabel())->toBe('Азыр · эртең 17:11 чейин');
});

test('лента, страница предложения и «Мои брони» показывают одну и ту же подпись', function () {
    $offer = windowOffer('2026-12-13 17:11', '2026-12-14 17:11');
    $buyer = User::factory()->create();
    Reservation::factory()->for($buyer)->for($offer)->create(['reserved_at' => '2026-12-13 19:55']);
    $this->travelTo(CarbonImmutable::parse('2026-12-13 20:00'));

    $this->get(route('home'))->assertSee('Сейчас · до 17:11 завтра');
    $this->get(route('offers.show', $offer))
        ->assertSee('Сейчас · до 17:11 завтра')
        // Вторая строка на странице предложения — тот же конец окна с днём.
        ->assertSee('Выдача идёт, до 17:11 завтра');
    $this->actingAs($buyer)->get(route('reservations.index'))->assertSee('Сейчас · до 17:11 завтра');
});
