<?php

use App\Actions\Reservations\CancelReservation;
use App\Actions\Reservations\ConfirmPickup;
use App\Actions\Reservations\ReserveOffer;
use App\Enums\ReservationStatus;
use App\Models\Offer;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;

// Транзакции с блокировками запускаются с повтором (attempts: 3).
// Настоящую взаимную блокировку в тесте устроить сложно, поэтому первая
// попытка падает с той же ошибкой, что даёт PostgreSQL при deadlock.
// Тест в наборе Concurrency: Laravel повторяет только внешнюю транзакцию,
// а обычные тесты сами работают внутри транзакции.

/**
 * Первое срабатывание события модели бросает ошибку deadlock, следующие — нет.
 * Возвращает счётчик срабатываний.
 *
 * @param  class-string<Offer|Reservation>  $model
 */
function failFirstUpdateWithDeadlock(string $model): ArrayObject
{
    $calls = new ArrayObject(['count' => 0]);

    $model::updating(function () use ($calls) {
        if (++$calls['count'] === 1) {
            throw new PDOException('SQLSTATE[40P01]: Deadlock detected: 7 ERROR:  deadlock detected');
        }
    });

    return $calls;
}

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 15:00'));
});

test('бронирование повторяется после deadlock, и остаток уменьшается один раз', function () {
    $offer = Offer::factory()->create(['quantity_total' => 3, 'quantity_available' => 3]);
    // Обновление офера идёт после вставки брони: проверяем, что та вставка откатилась.
    $calls = failFirstUpdateWithDeadlock(Offer::class);

    app(ReserveOffer::class)->handle(User::factory()->create(), $offer, 1);

    expect($calls['count'])->toBe(2)
        ->and(Reservation::count())->toBe(1)
        ->and($offer->fresh()->quantity_available)->toBe(2);
});

test('отмена брони повторяется после deadlock, и количество возвращается один раз', function () {
    $offer = Offer::factory()->create(['quantity_total' => 3, 'quantity_available' => 2]);
    $reservation = Reservation::factory()->for($offer)->create();
    $calls = failFirstUpdateWithDeadlock(Offer::class);

    app(CancelReservation::class)->handle($reservation);

    expect($calls['count'])->toBe(2)
        ->and($reservation->fresh()->status)->toBe(ReservationStatus::Cancelled)
        ->and($offer->fresh()->quantity_available)->toBe(3);
});

test('подтверждение выдачи повторяется после deadlock', function () {
    $reservation = Reservation::factory()->create(['pickup_code' => '123456']);
    $calls = failFirstUpdateWithDeadlock(Reservation::class);

    app(ConfirmPickup::class)->handle($reservation, '123456');

    expect($calls['count'])->toBe(2)
        ->and($reservation->fresh()->status)->toBe(ReservationStatus::PickedUp);
});
