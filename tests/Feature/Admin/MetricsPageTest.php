<?php

use App\Livewire\Admin\Metrics;
use App\Models\Partner;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

// Страница метрик читает представления. Здесь они подменены таблицами
// с заданными строками (fillView), так что проверяется только страница.

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 12:00'));
    $this->admin = User::factory()->admin()->create();
});

test('на пустых представлениях страница работает и вместо долей — прочерк', function () {
    $this->actingAs($this->admin)->get(route('admin.dashboard'))->assertOk();

    Livewire::actingAs($this->admin)->test(Metrics::class)
        // По умолчанию — последние 30 дней включая сегодня.
        ->assertSet('from', '2026-11-09')
        ->assertSet('to', '2026-12-08')
        ->assertSeeInOrder(['Sell-through', '—'])
        ->assertSeeInOrder(['Pickup rate', '—'])
        ->assertSee('За этот период данных нет.');
});

test('доли считаются из сумм за период, а не как среднее дневных долей', function () {
    $partner = Partner::factory()->create();

    fillView('metrics_partner_daily', [
        // День 1: 1 из 1 шт. забронирована (100 %), 1 из 1 брони выдана.
        ['day' => '2026-12-01', 'partner_id' => $partner->id, 'offers_published' => 1, 'units_published' => 1,
            'reservations' => 1, 'units_reserved' => 1, 'picked_up' => 1, 'units_picked_up' => 1, 'gmv' => 10000, 'commission' => 1200],
        // День 2: 0 из 99 шт. (0 %), броней нет.
        ['day' => '2026-12-02', 'partner_id' => $partner->id, 'offers_published' => 3, 'units_published' => 99],
    ]);

    // Из сумм: 1 / 100 = 1,0 %. Среднее дневных долей дало бы (100 % + 0 %) / 2 = 50 %.
    Livewire::actingAs($this->admin)->test(Metrics::class)
        ->assertSeeInOrder(['Sell-through', "1,0\u{00A0}%"])
        ->assertSeeInOrder(['Pickup rate', "100,0\u{00A0}%"])
        ->assertSeeInOrder(['GMV', "100\u{00A0}сом"])
        ->assertSeeInOrder(['Комиссия (по дню офера)', "12\u{00A0}сом"])
        ->assertSee('Для расчётов с заведениями используйте отчёт «Комиссия»')
        ->assertSeeHtml('href="'.route('admin.commission').'"');
});

test('период включает обе границы', function () {
    $partner = Partner::factory()->create();

    fillView('metrics_partner_daily', [
        ['day' => '2026-11-30', 'partner_id' => $partner->id, 'offers_published' => 1, 'units_published' => 7],
        ['day' => '2026-12-01', 'partner_id' => $partner->id, 'offers_published' => 1, 'units_published' => 11],
        ['day' => '2026-12-02', 'partner_id' => $partner->id, 'offers_published' => 1, 'units_published' => 13],
        ['day' => '2026-12-03', 'partner_id' => $partner->id, 'offers_published' => 1, 'units_published' => 17],
    ]);

    // 11 + 13 = 24 шт., дни 30 ноября и 3 декабря за границами.
    Livewire::actingAs($this->admin)->test(Metrics::class)
        ->set('from', '2026-12-01')
        ->set('to', '2026-12-02')
        ->assertSee('2 предложений, 24 шт.');
});

test('перевёрнутый или испорченный период — последние 30 дней', function (string $from, string $to) {
    $component = Livewire::actingAs($this->admin)->test(Metrics::class)
        ->set('from', $from)
        ->set('to', $to);

    expect($component->instance()->period()[0]->toDateString())->toBe('2026-11-09')
        ->and($component->instance()->period()[1]->toDateString())->toBe('2026-12-08');
})->with([
    ['2026-12-05', '2026-12-01'],
    ['2026-02-31', '2026-03-05'],
    ['вчера', '2026-12-01'],
]);

test('активные заведения: не меньше 3 дней публикаций за 7 дней до конца периода', function () {
    [$active, $twoDays, $old] = Partner::factory()->count(3)->create();

    fillView('metrics_partner_publish_days', [
        // 3 дня в окне 2 – 8 декабря — активно.
        ['partner_id' => $active->id, 'day' => '2026-12-02', 'offers' => 1],
        ['partner_id' => $active->id, 'day' => '2026-12-05', 'offers' => 2],
        ['partner_id' => $active->id, 'day' => '2026-12-08', 'offers' => 1],
        // 2 дня, хоть и много оферов, — нет.
        ['partner_id' => $twoDays->id, 'day' => '2026-12-06', 'offers' => 5],
        ['partner_id' => $twoDays->id, 'day' => '2026-12-07', 'offers' => 5],
        // Третий день — 1 декабря, за пределами 7 дней, — нет.
        ['partner_id' => $old->id, 'day' => '2026-12-01', 'offers' => 1],
        ['partner_id' => $old->id, 'day' => '2026-12-03', 'offers' => 1],
        ['partner_id' => $old->id, 'day' => '2026-12-04', 'offers' => 1],
    ]);

    expect(Livewire::actingAs($this->admin)->test(Metrics::class)->instance()->activePartners())->toBe(1);
});

test('повторные покупатели: не меньше 2 выдач за 30 дней до конца периода', function () {
    [$repeat, $once, $old] = User::factory()->count(3)->create();

    fillView('metrics_buyer_daily_pickups', [
        // Две выдачи в один день — уже повторный.
        ['user_id' => $repeat->id, 'day' => '2026-12-08', 'pickups' => 2],
        ['user_id' => $once->id, 'day' => '2026-12-01', 'pickups' => 1],
        // Первая выдача 8 ноября — за пределами 30 дней (9 ноября – 8 декабря).
        ['user_id' => $old->id, 'day' => '2026-11-08', 'pickups' => 1],
        ['user_id' => $old->id, 'day' => '2026-11-20', 'pickups' => 1],
    ]);

    expect(Livewire::actingAs($this->admin)->test(Metrics::class)->instance()->repeatBuyers())->toBe(1);
});

test('надёжность заведений: доли от броней, отмены после начала окна и «не выдано» отдельно', function () {
    $partner = Partner::factory()->create(['name' => 'Сомнительное кафе']);
    $quiet = Partner::factory()->create(['name' => 'Без броней']);

    fillView('metrics_partner_daily', [
        ['day' => '2026-12-01', 'partner_id' => $partner->id, 'reservations' => 6, 'picked_up' => 3, 'no_show' => 1,
            'disputes_opened' => 1, 'cancelled_by_partner' => 2, 'cancelled_by_partner_after_start' => 1, 'not_given' => 1],
        ['day' => '2026-12-02', 'partner_id' => $partner->id, 'reservations' => 2, 'picked_up' => 2],
        ['day' => '2026-12-02', 'partner_id' => $quiet->id, 'offers_published' => 1, 'units_published' => 3],
    ]);

    // Всего 8 броней: выдано 5 (62,5 %), no-show 1 (12,5 %), споры 1 (12,5 %),
    // отменило заведение 2 (25 %), из них после начала окна 1 (12,5 %), не выдано 1 (12,5 %).
    Livewire::actingAs($this->admin)->test(Metrics::class)
        ->assertSeeInOrder(['Сомнительное кафе', '8', "62,5\u{00A0}%", "12,5\u{00A0}%", "12,5\u{00A0}%", "25,0\u{00A0}%", "12,5\u{00A0}%", "12,5\u{00A0}%"])
        ->assertSeeInOrder(['Без броней', '0', '—']);
});

test('метрики доступны только админу', function () {
    foreach ([User::factory()->create(), User::factory()->partner()->create()] as $user) {
        $this->actingAs($user)->get(route('admin.dashboard'))->assertForbidden();
        Livewire::actingAs($user)->test(Metrics::class)->assertForbidden();
    }
});
