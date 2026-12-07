<?php

use App\Http\Controllers\Admin\CommissionCsvController;
use App\Livewire\Admin\Commission;
use App\Livewire\Partner\MonthlyReport;
use App\Models\Partner;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-08 12:00'));
    $this->admin = User::factory()->admin()->create();

    $this->bakery = Partner::factory()->create(['name' => 'Пекарня у дома', 'commission_rate_bp' => 1200]);
    $this->cafe = Partner::factory()->create(['name' => '=HYPERLINK("http://evil")', 'commission_rate_bp' => 1000]);

    fillView('commission_monthly', [
        ['month' => '2026-11-01', 'partner_id' => $this->bakery->id, 'pickups' => 3, 'gmv' => 123450, 'commission' => 14814],
        [
            'month' => '2026-12-01', 'partner_id' => $this->bakery->id, 'pickups' => 5, 'gmv' => 250000, 'commission' => 30000,
            'pickups_via_dispute' => 1, 'commission_via_dispute' => 3600, 'gmv_via_dispute' => 30000,
        ],
        ['month' => '2026-12-01', 'partner_id' => $this->cafe->id, 'pickups' => 2, 'gmv' => 40000, 'commission' => 4000],
    ]);
});

test('админ видит отчёт за выбранный месяц с итогом', function () {
    Livewire::actingAs($this->admin)->test(Commission::class)
        // По умолчанию — текущий месяц.
        ->assertSet('month', '2026-12')
        ->assertSee('Пекарня у дома')
        ->assertSeeHtml('data-test="commission-row"')
        // 30 000 + 4 000 тыйын = 340 сом.
        ->assertSeeInOrder(['Итого', "340\u{00A0}сом"])
        ->set('month', '2026-11')
        ->assertDontSee('HYPERLINK')
        ->assertSee("148,14\u{00A0}сом");
});

test('CSV: BOM, разделитель «;», суммы «1234,50», защита от формул', function () {
    $response = $this->actingAs($this->admin)->get(route('admin.commission.csv', ['month' => '2026-12']));

    $response->assertOk()
        ->assertHeader('Content-Type', 'text/csv; charset=UTF-8')
        ->assertDownload('commission-2026-12.csv');

    $csv = $response->streamedContent();

    expect($csv)->toStartWith("\u{FEFF}");

    $lines = explode("\n", trim(substr($csv, 3)));

    expect($lines)->toHaveCount(3)
        // fputcsv берёт в кавычки поля с пробелами и кавычками — это обычный CSV.
        ->and($lines[0])->toStartWith('Месяц;"ID заведения";Заведение;')
        // Строки по названию: «=HYPERLINK…» раньше «Пекарни». Кавычки внутри — удвоены.
        ->and($lines[1])->toBe("2026-12;{$this->cafe->id};\"'=HYPERLINK(\"\"http://evil\"\")\";10;2;400,00;40,00;0;0,00;0,00")
        ->and($lines[2])->toBe("2026-12;{$this->bakery->id};\"Пекарня у дома\";12;5;2500,00;300,00;1;300,00;36,00");
});

test('апостроф ставится перед = + - @ и не ставится перед обычным текстом', function (string $value, string $expected) {
    expect(CommissionCsvController::text($value))->toBe($expected);
})->with([
    ['=1+1', "'=1+1"],
    ['+996', "'+996"],
    ['-5', "'-5"],
    ['@SUM(A1)', "'@SUM(A1)"],
    ["\tTAB", "'\tTAB"],
    ['Кафе «Ала-Тоо»', 'Кафе «Ала-Тоо»'],
]);

test('CSV за несуществующий месяц — 404', function () {
    $this->actingAs($this->admin)->get('/admin/commission/2026-13.csv')->assertNotFound();
});

test('отчёт по комиссии и CSV доступны только админу', function () {
    $staff = User::factory()->partner($this->bakery)->create();

    foreach ([$staff, User::factory()->create()] as $user) {
        $this->actingAs($user)->get(route('admin.commission'))->assertForbidden();
        $this->actingAs($user)->get(route('admin.commission.csv', ['month' => '2026-12']))->assertForbidden();
    }
});

test('заведение видит свой отчёт, выдачи по спорам — отдельной строкой', function () {
    $staff = User::factory()->partner($this->bakery)->create();

    $this->actingAs($staff)->get(route('partner.report'))->assertOk();

    Livewire::actingAs($staff)->test(MonthlyReport::class)
        ->assertSet('month', '2026-12')
        // По коду: 5 − 1 = 4 выдачи на 2 500 − 300 = 2 200 сом, комиссия 300 − 36 = 264 сом.
        ->assertSeeInOrder(['Выдано по коду', '4', "2\u{00A0}200\u{00A0}сом", "264\u{00A0}сом"])
        ->assertSeeInOrder(['Подтверждено администратором по спору', '1', "300\u{00A0}сом", "36\u{00A0}сом"])
        ->assertSeeInOrder(['Итого', '5', "2\u{00A0}500\u{00A0}сом", "300\u{00A0}сом"])
        // Чужое заведение (4 000 тыйын комиссии) сюда не попадает.
        ->assertDontSee("40\u{00A0}сом");
});

test('месяц без выдач — нули', function () {
    $staff = User::factory()->partner($this->bakery)->create();

    // Месяц из адреса: assertSeeInOrder смотрит на ответ первого рендера.
    Livewire::withQueryParams(['month' => '2026-10'])->actingAs($staff)->test(MonthlyReport::class)
        ->assertSet('month', '2026-10')
        ->assertSeeInOrder(['Итого', '0', "0\u{00A0}сом"]);
});

test('отчёт заведения недоступен покупателю и админу', function () {
    $this->actingAs(User::factory()->create())->get(route('partner.report'))->assertForbidden();
    $this->actingAs($this->admin)->get(route('partner.report'))->assertForbidden();
});
