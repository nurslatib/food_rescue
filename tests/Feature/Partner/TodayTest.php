<?php

use App\Models\Offer;
use App\Models\Partner;
use App\Models\Reservation;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 15:00'));
    $this->staff = User::factory()->partner()->create();
    $this->actingAs($this->staff);
});

test('видны сегодняшние оферы своего заведения, без вчерашних и чужих', function () {
    Offer::factory()->for($this->staff->partner)->create(['title' => 'Сегодняшний бокс']);
    Offer::factory()->for($this->staff->partner)->expired()->create(['title' => 'Утренний бокс']);
    Offer::factory()->for($this->staff->partner)->create([
        'title' => 'Вчерашний бокс',
        'pickup_start' => now()->subDay(),
        'pickup_end' => now()->subDay()->addHours(2),
    ]);
    Offer::factory()->create(['title' => 'Чужой бокс']);

    $this->get(route('partner.today'))
        ->assertOk()
        ->assertSee('Сегодняшний бокс')
        ->assertSee('Утренний бокс')
        ->assertDontSee('Вчерашний бокс')
        ->assertDontSee('Чужой бокс');
});

test('телефон покупателя виден только у активной брони, код выдачи — нигде', function () {
    $offer = Offer::factory()->for($this->staff->partner)->create();
    $active = Reservation::factory()->for($offer)
        ->for(User::factory()->state(['phone' => '+996555111111']))
        ->create(['pickup_code' => '246810']);
    $done = Reservation::factory()->for($offer)->pickedUp()
        ->for(User::factory()->state(['phone' => '+996555222222']))
        ->create(['pickup_code' => '135791']);
    $cancelled = Reservation::factory()->for($offer)->cancelled()
        ->for(User::factory()->state(['phone' => '+996555333333']))
        ->create(['pickup_code' => '975310']);

    $response = $this->get(route('partner.today'))->assertOk();

    $response->assertSee($active->user->name)
        ->assertSee('+996 555 11-11-11')
        ->assertSee($done->user->name)
        ->assertDontSee('+996555222222')
        ->assertDontSee('+996 555 22-22-22')
        ->assertDontSee('+996 555 33-33-33')
        ->assertDontSee('246810')
        ->assertDontSee('135791')
        ->assertDontSee('975310');
});

test('остаток показывается в карточке офера', function () {
    Offer::factory()->for($this->staff->partner)->create(['quantity_total' => 5, 'quantity_available' => 2]);

    $this->get(route('partner.today'))->assertSee('Осталось 2 из 5');
});

test('заведение на модерации видит плашку и не видит кнопку публикации', function () {
    $staff = User::factory()->partner(Partner::factory()->pending()->create())->create();

    $this->actingAs($staff)->get(route('partner.today'))
        ->assertOk()
        ->assertSee('Заявка на модерации')
        ->assertDontSee(route('partner.offers.create'));
});

test('приостановленное заведение видит предупреждение', function () {
    $staff = User::factory()->partner(Partner::factory()->suspended()->create())->create();

    $this->actingAs($staff)->get(route('partner.today'))
        ->assertOk()
        ->assertSee('Заведение приостановлено');
});

test('число запросов не растёт с числом броней (нет N+1)', function () {
    $offer = Offer::factory()->for($this->staff->partner)->create(['quantity_total' => 20, 'quantity_available' => 20]);

    $countQueries = function () {
        DB::flushQueryLog();
        DB::enableQueryLog();
        $this->get(route('partner.today'))->assertOk();

        return count(DB::getQueryLog());
    };

    Reservation::factory()->for($offer)->create();
    $withOne = $countQueries();

    Reservation::factory()->for($offer)->count(9)->create();
    $withTen = $countQueries();

    expect($withTen)->toBe($withOne);
});
