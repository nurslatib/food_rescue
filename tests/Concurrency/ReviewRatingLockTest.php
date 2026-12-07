<?php

use App\Actions\Reviews\SubmitReview;
use App\Models\Reservation;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// Пересчёт рейтинга идёт под блокировкой строки заведения: пока другая
// транзакция держит её (например, считает рейтинг для своего отзыва),
// новый отзыв ждёт и не пересчитывает среднее без чужой оценки.

beforeEach(function () {
    config(['database.connections.locker' => config('database.connections.pgsql')]);
});

afterEach(function () {
    DB::connection('locker')->rollBack();
    DB::purge('locker');
    DB::statement('reset lock_timeout');
});

test('отзыв ждёт, пока строку заведения держит другая транзакция', function () {
    $reservation = Reservation::factory()->pickedUp()->create();

    $locker = DB::connection('locker');
    $locker->beginTransaction();
    $locker->select('select id from partners where id = ? for update', [$reservation->offer->partner_id]);

    DB::statement("set lock_timeout = '300ms'");

    try {
        app(SubmitReview::class)->handle($reservation, 5);
        $this->fail('Рейтинг пересчитан, не дожидаясь блокировки строки заведения.');
    } catch (QueryException $e) {
        // 55P03 — lock_not_available: запрос ждал именно блокировку.
        expect($e->getCode())->toBe('55P03');
    }
});
