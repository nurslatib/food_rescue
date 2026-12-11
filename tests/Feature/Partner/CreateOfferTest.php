<?php

use App\Enums\OfferKind;
use App\Livewire\Partner\CreateOffer;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Livewire\Livewire;

// Форма публикации и «Повторить вчерашний».

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 15:00'));
    $this->staff = User::factory()->partner()->create();
    $this->actingAs($this->staff);
});

test('форма открывается с заполненными значениями по умолчанию', function () {
    $this->get(route('partner.offers.create'))->assertOk();

    Livewire::test(CreateOffer::class)
        ->assertSet('kind', 'surprise_box')
        ->assertSet('title', 'Сюрприз-бокс')
        ->assertSet('quantity_total', 3)
        ->assertSet('pickup_day', 'today')
        ->assertSet('pickup_from', '16:00')
        ->assertSet('pickup_to', '18:00');
});

test('партнёр публикует офер, цены переводятся в тыйыны', function () {
    Livewire::test(CreateOffer::class)
        ->set('original_price', '300,50')
        ->set('price', '150')
        ->set('quantity_total', 4)
        ->set('pickup_from', '18:00')
        ->set('pickup_to', '20:00')
        ->call('publish')
        ->assertHasNoErrors()
        ->assertRedirect(route('partner.today'));

    $offer = Offer::sole();

    expect($offer->partner_id)->toBe($this->staff->partner_id)
        ->and($offer->original_price)->toBe(30050)
        ->and($offer->price)->toBe(15000)
        ->and($offer->quantity_available)->toBe(4)
        ->and($offer->pickup_start->toDateTimeString())->toBe('2026-12-03 18:00:00')
        ->and($offer->pickup_end->toDateTimeString())->toBe('2026-12-03 20:00:00');
});

test('ошибка бизнес-правила показывается у поля формы', function () {
    Livewire::test(CreateOffer::class)
        ->set('original_price', '100')
        ->set('price', '90')
        ->call('publish')
        ->assertHasErrors(['price']);

    expect(Offer::count())->toBe(0);
});

test('нечисловая цена не принимается', function () {
    Livewire::test(CreateOffer::class)
        ->set('original_price', 'сто')
        ->set('price', '0')
        ->call('publish')
        ->assertHasErrors(['original_price', 'price']);
});

test('подсказка показывает скидку', function () {
    Livewire::test(CreateOffer::class)
        ->set('original_price', '200')
        ->set('price', '150')
        ->assertSee('Скидка 25%');
});

test('товар без даты «годен до» не публикуется', function () {
    Livewire::test(CreateOffer::class)
        ->set('kind', 'item')
        ->set('product_id', Product::factory()->for($this->staff->partner)->create()->id)
        ->set('best_before', '')
        ->set('original_price', '1000')
        ->set('price', '500')
        ->call('publish')
        ->assertHasErrors(['best_before']);
});

test('неодобренное заведение и покупатель не открывают форму', function () {
    $pending = User::factory()->partner(Partner::factory()->pending()->create())->create();
    $this->actingAs($pending)->get(route('partner.offers.create'))->assertForbidden();

    $this->actingAs(User::factory()->create())->get(route('partner.offers.create'))->assertForbidden();
});

test('«Повторить вчерашний» сдвигает окно на сегодня и не копирует срок годности', function () {
    $product = Product::factory()->for($this->staff->partner)->create(['name' => 'Торт «Медовик»', 'default_original_price' => null]);
    $yesterday = Offer::factory()->fromProduct($product)->create([
        'original_price' => 120050,
        'price' => 60000,
        'quantity_total' => 2,
        'quantity_available' => 0,
        'pickup_start' => CarbonImmutable::parse('2026-12-02 19:00'),
        'pickup_end' => CarbonImmutable::parse('2026-12-02 21:30'),
        'best_before' => CarbonImmutable::parse('2026-12-02'),
    ]);

    Livewire::test(CreateOffer::class)
        ->call('repeat', $yesterday->id)
        ->assertSet('kind', OfferKind::Item->value)
        ->assertSet('title', 'Торт «Медовик»')
        ->assertSet('original_price', '1200,50')
        ->assertSet('price', '600')
        ->assertSet('quantity_total', 2)
        ->assertSet('pickup_day', 'today')
        ->assertSet('pickup_from', '19:00')
        ->assertSet('pickup_to', '21:30')
        ->assertSet('best_before', '');
});

test('в «Повторить вчерашний» только вчерашние оферы своего заведения', function () {
    $partner = $this->staff->partner;
    $yesterday = Offer::factory()->for($partner)->create(['pickup_start' => now()->subDay(), 'pickup_end' => now()->subDay()->addHours(2)]);
    Offer::factory()->for($partner)->create(['pickup_start' => now()->subDays(2), 'pickup_end' => now()->subDays(2)->addHours(2)]);
    Offer::factory()->for($partner)->create();
    $foreign = Offer::factory()->create(['pickup_start' => now()->subDay(), 'pickup_end' => now()->subDay()->addHours(2)]);

    $component = Livewire::test(CreateOffer::class);

    expect($component->instance()->yesterdayOffers->pluck('id')->all())->toBe([$yesterday->id]);

    $component->call('repeat', $foreign->id)->assertStatus(404);
});
