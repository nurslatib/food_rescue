<?php

use App\Actions\Reservations\ReserveOffer;
use App\Models\Offer;
use App\Models\User;
use Illuminate\Database\QueryException;
use Illuminate\Support\Facades\DB;

// Доказываем, что ReserveOffer действительно берёт блокировку строки офера:
// пока другое соединение держит офер, бронирование ждёт и падает по таймауту.

beforeEach(function () {
    config(['database.connections.locker' => config('database.connections.pgsql')]);
});

afterEach(function () {
    DB::connection('locker')->rollBack();
    DB::purge('locker');
    DB::statement('reset lock_timeout');
});

test('бронирование ждёт, пока строку офера держит другая транзакция', function () {
    $offer = Offer::factory()->create(['quantity_total' => 1, 'quantity_available' => 1]);
    $buyer = User::factory()->create();

    // «Другой покупатель» в соседнем соединении взял офер и ещё не закончил транзакцию.
    $locker = DB::connection('locker');
    $locker->beginTransaction();
    $locker->select('select id from offers where id = ? for update', [$offer->id]);

    // Не ждём бесконечно: через 300 мс PostgreSQL прервёт ожидание блокировки.
    DB::statement("set lock_timeout = '300ms'");

    try {
        app(ReserveOffer::class)->handle($buyer, $offer, 1);
        $this->fail('Бронирование прошло, не дожидаясь блокировки офера.');
    } catch (QueryException $e) {
        // 55P03 — lock_not_available: запрос ждал именно блокировку.
        expect($e->getCode())->toBe('55P03');
    }

    expect($offer->refresh()->quantity_available)->toBe(1);
});

test('после освобождения строки бронирование проходит', function () {
    $offer = Offer::factory()->create(['quantity_total' => 1, 'quantity_available' => 1]);
    $buyer = User::factory()->create();

    $locker = DB::connection('locker');
    $locker->beginTransaction();
    $locker->select('select id from offers where id = ? for update', [$offer->id]);
    $locker->rollBack();

    app(ReserveOffer::class)->handle($buyer, $offer, 1);

    expect($offer->refresh()->quantity_available)->toBe(0);
});
