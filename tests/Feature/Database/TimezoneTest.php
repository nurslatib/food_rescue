<?php

use App\Models\Offer;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

test('приложение и подключение к базе работают в Asia/Bishkek', function () {
    expect(config('app.timezone'))->toBe('Asia/Bishkek')
        ->and(DB::selectOne('SHOW timezone')->TimeZone)->toBe('Asia/Bishkek');
});

test('время сохраняется в базе и читается обратно без сдвига', function () {
    $start = CarbonImmutable::parse('2026-12-03 18:30:00', 'Asia/Bishkek');

    $offer = Offer::factory()->create([
        'pickup_start' => $start,
        'pickup_end' => $start->addHours(2),
    ]);

    $fresh = $offer->fresh();
    expect($fresh->pickup_start->equalTo($start))->toBeTrue()
        ->and($fresh->pickup_start->format('H:i'))->toBe('18:30');

    // В timestamptz хранится момент времени: в UTC это 12:30 (Бишкек = UTC+6).
    $utc = DB::selectOne(
        "SELECT to_char(pickup_start AT TIME ZONE 'UTC', 'HH24:MI') AS t FROM offers WHERE id = ?",
        [$offer->id],
    )->t;

    expect($utc)->toBe('12:30');
});
