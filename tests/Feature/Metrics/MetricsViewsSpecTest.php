<?php

use App\Actions\Reservations\ConfirmPickup;
use App\Actions\Reservations\ResolveDispute;
use App\Enums\CancelledBy;
use App\Enums\CancelReasonCode;
use App\Enums\DisputeOutcome;
use App\Enums\DisputeReason;
use App\Enums\OfferStatus;
use App\Enums\ReservationStatus;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/*
| Спецификация SQL-представлений (миграция create_metrics_views): небольшой набор
| данных и числа, которые представления должны на нём вернуть. Пока у представлений
| заготовки (WHERE false), тесты пропущены. Когда запросы будут написаны, снимите
| ->skip — тесты проверят их.
|
| Все времена — по Бишкеку (UTC+6). Ловушки набора:
| - у офера O1 пять броней: JOIN оферов с бронями размножает строки офера,
|   и sum(quantity_total) по такому JOIN даст 6 × 5 = 30 вместо 6;
| - офер O2 без броней: при INNER JOIN с бронями он пропадёт из публикаций;
| - бронь r3 отменена покупателем — в reservations не считается;
| - r8 — «Заказ не выдан» (исход спора): cancelled_at = конец окна O5, то есть после
|   его начала, но в cancelled_by_partner и cancelled_by_partner_after_start
|   не входит — только в not_given;
| - O3 начинается в 23:30, O4 — в 00:30 (в UTC это ещё 30 ноября, 18:30):
|   ts::date при поясе сессии UTC отнесёт O4 и выдачу r6 к 30 ноября и к ноябрю;
| - выдачи r5 (30 ноября 23:50) и r6 (1 декабря 00:40) — по разные стороны
|   границы месяца;
| - спор r7 по офферу 29 ноября разобран 2 декабря: в commission_monthly он в декабре,
|   а в metrics_partner_daily и metrics_buyer_daily_pickups — 29 ноября.
|
| Перед чтением представлений пояс сессии ставится в UTC, как у Power BI:
| результат не должен от него зависеть.
*/

const SPEC_PENDING = 'ждёт SQL-запросов представлений (миграция create_metrics_views)';

/**
 * Создаёт набор данных и возвращает участников по именам из комментариев.
 *
 * @return array<string, Partner|User|Offer|Reservation>
 */
function metricsSpecDataset(): array
{
    test()->travelTo(CarbonImmutable::parse('2026-11-29 08:00'));

    $admin = User::factory()->admin()->create();
    [$x, $y, $z, $w] = User::factory()->count(4)->create();

    // A — ставка 10 %, бокс 100 сом; B — ставка 12 %, бокс 150 сом.
    $a = Partner::factory()->create(['name' => 'A', 'commission_rate_bp' => 1000]);
    $b = Partner::factory()->create(['name' => 'B', 'commission_rate_bp' => 1200]);

    $offer = fn (Partner $partner, string $start, string $end, int $total, int $available, string $createdAt, OfferStatus $status = OfferStatus::Expired) => Offer::factory()->for($partner)->create([
        'original_price' => $partner->is($a) ? 20000 : 30000,
        'price' => $partner->is($a) ? 10000 : 15000,
        'quantity_total' => $total,
        'quantity_available' => $available,
        'pickup_start' => $start,
        'pickup_end' => $end,
        'status' => $status,
        'created_at' => $createdAt,
    ]);

    // Выданная бронь с комиссией по ставке заведения, как её считает ConfirmPickup.
    $pickedUp = function (Offer $offer, User $user, int $quantity, string $reservedAt, string $pickedUpAt) {
        $total = $offer->price * $quantity;

        return Reservation::factory()->for($offer)->for($user)->create([
            'quantity' => $quantity,
            'status' => ReservationStatus::PickedUp,
            'reserved_at' => $reservedAt,
            'picked_up_at' => $pickedUpAt,
            'commission_amount' => ConfirmPickup::commission($total, $offer->partner->commission_rate_bp),
        ]);
    };

    $partnerCancel = fn (Offer $offer, User $user, string $cancelledAt, CancelReasonCode $code) => Reservation::factory()->for($offer)->for($user)
        ->cancelledByPartner($code)
        ->create(['reserved_at' => '2026-11-30 17:00', 'cancelled_at' => $cancelledAt]);

    $noShow = fn (Offer $offer, User $user, int $quantity, ?string $disputedAt = null, ?DisputeReason $reason = null) => Reservation::factory()->for($offer)->for($user)->create([
        'quantity' => $quantity,
        'status' => $disputedAt ? ReservationStatus::Disputed : ReservationStatus::NoShow,
        'reserved_at' => '2026-11-29 15:00',
        'no_show_at' => '2026-11-29 23:00',
        'disputed_at' => $disputedAt,
        'dispute_reason' => $reason,
    ]);

    // --- Заведение A ---------------------------------------------------------

    // O1: 30 ноября 19:00–21:00, 6 шт. Остаток 1: r3 вернула свою штуку.
    $o1 = $offer($a, '2026-11-30 19:00', '2026-11-30 21:00', 6, 1, '2026-11-30 09:00');
    $r1 = $pickedUp($o1, $x, 2, '2026-11-30 17:00', '2026-11-30 19:30');   // 200 сом, комиссия 20 сом
    $r2 = $pickedUp($o1, $y, 1, '2026-11-30 17:10', '2026-11-30 20:00');   // 100 сом, комиссия 10 сом
    $r3 = Reservation::factory()->for($o1)->for($w)->cancelled()->create([
        'reserved_at' => '2026-11-30 17:20', 'cancelled_at' => '2026-11-30 18:00',
    ]);
    $r4 = $partnerCancel($o1, $w, '2026-11-30 19:10', CancelReasonCode::SoldOut);       // после начала окна
    $r11 = $partnerCancel($o1, $z, '2026-11-30 18:30', CancelReasonCode::ClosingEarly); // до начала окна

    // O2: 30 ноября 10:00–12:00, 3 шт., броней нет.
    $o2 = $offer($a, '2026-11-30 10:00', '2026-11-30 12:00', 3, 3, '2026-11-30 08:00');

    // O3: окно с 23:30 30 ноября до 00:20 1 декабря. Бронь в 23:30, выдача в ноябре.
    $o3 = $offer($a, '2026-11-30 23:30', '2026-12-01 00:20', 2, 1, '2026-11-30 21:00');
    $r5 = $pickedUp($o3, $y, 1, '2026-11-30 23:30', '2026-11-30 23:50');   // 100 сом, комиссия 10 сом

    // O4: окно 1 декабря 00:30–01:30, создан в 00:10. Бронь в 00:30, выдача в декабре.
    $o4 = $offer($a, '2026-12-01 00:30', '2026-12-01 01:30', 2, 1, '2026-12-01 00:10');
    $r6 = $pickedUp($o4, $x, 1, '2026-12-01 00:30', '2026-12-01 00:40');   // 100 сом, комиссия 10 сом

    // --- Заведение B ---------------------------------------------------------

    // O5: 29 ноября 19:00–21:00, 5 шт., всё забронировано, никто не получил по коду.
    $o5 = $offer($b, '2026-11-29 19:00', '2026-11-29 21:00', 5, 0, '2026-11-29 12:00', OfferStatus::SoldOut);
    $r7 = $noShow($o5, $z, 2, '2026-11-30 10:00', DisputeReason::PickedUp);  // 300 сом
    $r8 = $noShow($o5, $z, 1, '2026-11-30 10:05', DisputeReason::NotGiven);
    $r9 = $noShow($o5, $w, 1, '2026-11-30 11:00', DisputeReason::PickedUp);  // спор не разобран
    $r10 = $noShow($o5, $x, 1);                                             // no-show без спора

    // Споры r7 и r8 админ разбирает 2 декабря, в следующем месяце.
    test()->travelTo(CarbonImmutable::parse('2026-12-02 11:00'));
    app(ResolveDispute::class)->handle($r7, DisputeOutcome::PickedUp, $admin);  // picked_up_at = 29.11 21:00, комиссия 36 сом
    test()->travelTo(CarbonImmutable::parse('2026-12-02 12:00'));
    app(ResolveDispute::class)->handle($r8, DisputeOutcome::NotGiven, $admin);  // cancelled_at = конец окна O5, 29.11 21:00

    test()->travelTo(CarbonImmutable::parse('2026-12-03 12:00'));

    return compact('a', 'b', 'x', 'y', 'z', 'w', 'o1', 'o2', 'o3', 'o4', 'o5', 'r1', 'r2', 'r3', 'r4', 'r5', 'r6', 'r7', 'r8', 'r9', 'r10', 'r11');
}

/**
 * Строки представления как массивы с целыми числами, в заданном порядке.
 * Пояс сессии — UTC, как у Power BI: результат не должен от него зависеть.
 *
 * @param  list<string>  $orderBy
 * @return list<array<string, int|string>>
 */
function metricsSpecRows(string $view, array $orderBy): array
{
    DB::statement("SET TIME ZONE 'UTC'");

    $query = DB::table($view);
    foreach ($orderBy as $column) {
        $query->orderBy($column);
    }

    return $query->get()
        ->map(fn (stdClass $row) => array_map(fn ($value) => is_numeric($value) ? (int) $value : $value, (array) $row))
        ->all();
}

test('набор данных собирается и согласован с ограничениями базы', function () {
    $d = metricsSpecDataset();

    // Это проверка самого набора, а не представлений: если она падает,
    // ожидаемые числа ниже относятся уже к другим данным.
    expect(Reservation::count())->toBe(11)
        ->and($d['r7']->fresh()->picked_up_at->equalTo(CarbonImmutable::parse('2026-11-29 21:00')))->toBeTrue()
        ->and($d['r7']->fresh()->commission_amount)->toBe(3600)
        ->and($d['r8']->fresh()->cancel_reason_code)->toBe(CancelReasonCode::NotGiven)
        ->and($d['r8']->fresh()->cancelled_by)->toBe(CancelledBy::Partner)
        ->and($d['r8']->fresh()->cancelled_at->equalTo(CarbonImmutable::parse('2026-11-29 21:00')))->toBeTrue()
        ->and($d['r1']->fresh()->commission_amount)->toBe(2000)
        ->and($d['o2']->reservations()->count())->toBe(0);
});

test('metrics_partner_daily', function () {
    $d = metricsSpecDataset();

    expect(metricsSpecRows('metrics_partner_daily', ['partner_id', 'day']))->toBe([
        [
            // A, 30 ноября: O1, O2, O3 (O3 начинается в 23:30 — ещё 30-е).
            'day' => '2026-11-30',
            'partner_id' => $d['a']->id,
            'offers_published' => 3,
            'units_published' => 11,          // 6 + 3 + 2; при размножении строк JOIN было бы больше
            'reservations' => 5,              // O1: r1, r2, r4, r11 (r3 отменил покупатель — не в счёт); O3: r5
            'units_reserved' => 6,            // 2 + 1 + 1 + 1 + 1
            'picked_up' => 3,                 // r1, r2, r5
            'units_picked_up' => 4,           // 2 + 1 + 1
            'no_show' => 0,
            'disputes_opened' => 0,
            'disputes_open' => 0,
            'cancelled_by_partner' => 2,      // r4, r11
            'cancelled_by_partner_after_start' => 1, // r4: 19:10 ≥ 19:00; r11 отменена в 18:30, до начала
            'not_given' => 0,
            'gmv' => 40000,                   // 20 000 + 10 000 + 10 000
            'commission' => 4000,             // 10 % от 40 000
        ],
        [
            // A, 1 декабря: O4 (00:30 по Бишкеку; в UTC это 30 ноября 18:30).
            'day' => '2026-12-01',
            'partner_id' => $d['a']->id,
            'offers_published' => 1,
            'units_published' => 2,
            'reservations' => 1,              // r6
            'units_reserved' => 1,
            'picked_up' => 1,
            'units_picked_up' => 1,
            'no_show' => 0,
            'disputes_opened' => 0,
            'disputes_open' => 0,
            'cancelled_by_partner' => 0,
            'cancelled_by_partner_after_start' => 0,
            'not_given' => 0,
            'gmv' => 10000,
            'commission' => 1000,
        ],
        [
            // B, 29 ноября: O5. Спор r7 разобран 2 декабря, но день — день офера.
            'day' => '2026-11-29',
            'partner_id' => $d['b']->id,
            'offers_published' => 1,
            'units_published' => 5,
            'reservations' => 4,              // r7, r8, r9, r10; r8 (not_given) — входит
            'units_reserved' => 5,            // 2 + 1 + 1 + 1
            'picked_up' => 1,                 // r7 — по спору
            'units_picked_up' => 2,
            'no_show' => 1,                   // r10; r9 сейчас disputed
            'disputes_opened' => 3,           // r7, r8, r9 — у всех есть disputed_at
            'disputes_open' => 1,             // r9
            'cancelled_by_partner' => 0,      // r8 — not_given, сюда не входит
            'cancelled_by_partner_after_start' => 0, // r8 отменена в 21:00, после начала окна, но она not_given
            'not_given' => 1,                 // r8
            'gmv' => 30000,                   // r7: 2 × 15 000
            'commission' => 3600,             // 12 % от 30 000
        ],
    ]);
})->skip(SPEC_PENDING);

test('metrics_partner_publish_days', function () {
    $d = metricsSpecDataset();

    // День — дата offers.created_at по Бишкеку.
    expect(metricsSpecRows('metrics_partner_publish_days', ['partner_id', 'day']))->toBe([
        ['partner_id' => $d['a']->id, 'day' => '2026-11-30', 'offers' => 3], // O2 08:00, O1 09:00, O3 21:00
        ['partner_id' => $d['a']->id, 'day' => '2026-12-01', 'offers' => 1], // O4 00:10 (в UTC — ещё 30 ноября)
        ['partner_id' => $d['b']->id, 'day' => '2026-11-29', 'offers' => 1], // O5
    ]);
})->skip(SPEC_PENDING);

test('metrics_buyer_daily_pickups', function () {
    $d = metricsSpecDataset();

    // День — дата picked_up_at по Бишкеку. Ни r3, ни отменённые, ни no-show сюда не попадают.
    $expected = collect([
        ['user_id' => $d['x']->id, 'day' => '2026-11-30', 'pickups' => 1], // r1
        ['user_id' => $d['x']->id, 'day' => '2026-12-01', 'pickups' => 1], // r6 в 00:40 — уже декабрь
        ['user_id' => $d['y']->id, 'day' => '2026-11-30', 'pickups' => 2], // r2 в 20:00 и r5 в 23:50
        ['user_id' => $d['z']->id, 'day' => '2026-11-29', 'pickups' => 1], // r7: picked_up_at = конец окна O5
    ])->sortBy(['user_id', 'day'])->values()->all();

    expect(metricsSpecRows('metrics_buyer_daily_pickups', ['user_id', 'day']))->toBe($expected);
})->skip(SPEC_PENDING);

test('commission_monthly', function () {
    $d = metricsSpecDataset();

    // Месяц — COALESCE(dispute_resolved_at, picked_up_at) по Бишкеку.
    expect(metricsSpecRows('commission_monthly', ['month', 'partner_id']))->toBe([
        [
            // A, ноябрь: r1, r2, r5 (r5 в 23:50 30 ноября — ещё ноябрь).
            'month' => '2026-11-01',
            'partner_id' => $d['a']->id,
            'pickups' => 3,
            'gmv' => 40000,                   // 20 000 + 10 000 + 10 000
            'commission' => 4000,             // 2 000 + 1 000 + 1 000
            'pickups_via_dispute' => 0,
            'commission_via_dispute' => 0,
            'gmv_via_dispute' => 0,
        ],
        [
            // A, декабрь: r6 в 00:40 1 декабря (в UTC — ещё 30 ноября).
            'month' => '2026-12-01',
            'partner_id' => $d['a']->id,
            'pickups' => 1,
            'gmv' => 10000,
            'commission' => 1000,
            'pickups_via_dispute' => 0,
            'commission_via_dispute' => 0,
            'gmv_via_dispute' => 0,
        ],
        [
            // B, декабрь: r7 выдан 29 ноября, но спор разобран 2 декабря — учёт в декабре.
            // Строки B за ноябрь нет: закрытый месяц задним числом не меняется.
            'month' => '2026-12-01',
            'partner_id' => $d['b']->id,
            'pickups' => 1,
            'gmv' => 30000,
            'commission' => 3600,
            'pickups_via_dispute' => 1,
            'commission_via_dispute' => 3600,
            'gmv_via_dispute' => 30000,       // r7: 2 × 15 000
        ],
    ]);
})->skip(SPEC_PENDING);
