<?php

use App\Enums\ReservationStatus;
use App\Models\Offer;
use App\Models\Reservation;
use Illuminate\Support\Facades\DB;
use Illuminate\Support\Facades\Process;

// Гонка планировщика с выдачей: сотрудник подтвердил выдачу, а в тот же момент
// планировщик отмечает no-show. MarkNoShows — один UPDATE с status = reserved
// в WHERE: PostgreSQL дождётся конца транзакции выдачи, перепроверит условие
// и выданную бронь не тронет.
//
// Планировщик здесь — отдельный процесс (artisan), иначе его UPDATE ждал бы
// блокировку в том же PHP-процессе, который должен её отпустить.

beforeEach(function () {
    config(['database.connections.locker' => config('database.connections.pgsql')]);
});

afterEach(function () {
    DB::purge('locker');
});

test('выдача, подтверждённая параллельно, не перезаписывается в no_show', function () {
    // Время реальное: дочерний процесс не знает о travelTo.
    $grace = config('foodrescue.reservation.no_show_grace_minutes');
    $offer = Offer::factory()->create([
        'pickup_start' => now()->subMinutes($grace + 180),
        'pickup_end' => now()->subMinutes($grace + 1),
    ]);
    $reservation = Reservation::factory()->for($offer)->create();

    // «Сотрудник» выдал бронь, но транзакция ещё не закончилась: строка заблокирована.
    $locker = DB::connection('locker');
    $locker->beginTransaction();
    $locker->update(
        "update reservations set status = 'picked_up', picked_up_at = now(), commission_amount = 0 where id = ?",
        [$reservation->id],
    );

    $scheduler = Process::env(['DB_DATABASE' => config('database.connections.pgsql.database')])
        ->start('php artisan foodrescue:mark-no-shows');

    // Даём планировщику дойти до UPDATE и встать в ожидание блокировки.
    usleep(1_500_000);
    expect($scheduler->running())->toBeTrue();

    $locker->commit();
    $result = $scheduler->wait();

    expect($result->successful())->toBeTrue($result->errorOutput())
        ->and($result->output())->toContain('Отмечено no-show: 0');

    $reservation->refresh();

    expect($reservation->status)->toBe(ReservationStatus::PickedUp)
        ->and($reservation->no_show_at)->toBeNull();
});
