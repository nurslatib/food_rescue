<?php

use App\Actions\Offers\PublishOffer;
use App\Actions\Products\ArchiveProduct;
use App\Actions\Products\SaveProduct;
use App\Enums\OfferKind;
use App\Livewire\Partner\CreateOffer;
use App\Models\Offer;
use App\Models\Product;
use App\Models\User;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Livewire\Livewire;

beforeEach(function () {
    $this->travelTo(CarbonImmutable::parse('2026-12-03 15:00'));
    $this->staff = User::factory()->partner()->create();
    $this->partner = $this->staff->partner;
    $this->product = Product::factory()->for($this->partner)->withPhoto()->create([
        'name' => 'Торт «Медовик»',
        'description' => 'Целый, 1 кг',
        'default_original_price' => 120000,
    ]);
    $this->actingAs($this->staff);
});

/**
 * Данные офера-товара для PublishOffer.
 *
 * @return array<string, mixed>
 */
function itemOfferData(array $overrides = []): array
{
    return [
        'kind' => OfferKind::Item,
        'original_price' => 120000,
        'price' => 60000,
        'quantity_total' => 2,
        'pickup_start' => now()->addHour(),
        'pickup_end' => now()->addHours(3),
        'best_before' => today(),
        ...$overrides,
    ];
}

test('форма: выбор товара подставляет название, описание и обычную цену', function () {
    Livewire::test(CreateOffer::class)
        ->set('kind', 'item')
        ->set('product_id', $this->product->id)
        ->assertSet('title', 'Торт «Медовик»')
        ->assertSet('description', 'Целый, 1 кг')
        ->assertSet('original_price', '1200')
        ->assertSeeHtml('data-test="product-snapshot"');
});

test('форма публикует офер-товар со снимком товара; обычную цену можно поменять', function () {
    Livewire::test(CreateOffer::class)
        ->set('kind', 'item')
        ->set('product_id', $this->product->id)
        // Название из формы игнорируется: у офера-товара оно из каталога.
        ->set('title', 'Подменённое название')
        ->set('original_price', '1300')
        ->set('price', '650')
        ->call('publish')
        ->assertHasNoErrors();

    $offer = Offer::sole();

    expect($offer->product_id)->toBe($this->product->id)
        ->and($offer->title)->toBe('Торт «Медовик»')
        ->and($offer->description)->toBe('Целый, 1 кг')
        ->and($offer->image_path)->toBe($this->product->image_path)
        ->and($offer->thumb_path)->toBe($this->product->thumb_path)
        ->and($offer->original_price)->toBe(130000);
});

test('офер-товар без товара каталога не публикуется', function () {
    Livewire::test(CreateOffer::class)
        ->set('kind', 'item')
        ->set('original_price', '1000')
        ->set('price', '500')
        ->call('publish')
        ->assertHasErrors(['product_id' => 'required_if']);

    expectValidationError(fn () => app(PublishOffer::class)->handle($this->partner, itemOfferData()), 'product_id');
});

test('архивный товар недоступен при создании офера', function () {
    app(ArchiveProduct::class)->handle($this->product);

    // В списке выбора его нет…
    expect(Livewire::test(CreateOffer::class)->instance()->productOptions)->toBeEmpty();

    // …и подставить его id в обход списка тоже нельзя.
    Livewire::test(CreateOffer::class)
        ->set('kind', 'item')
        ->set('product_id', $this->product->id)
        ->assertSet('product_id', null);

    expectValidationError(
        fn () => app(PublishOffer::class)->handle($this->partner, itemOfferData(), $this->product),
        'product_id',
    );
});

test('чужой товар: форма его не принимает, Action отказывает в доступе', function () {
    $foreign = Product::factory()->create();

    // id чужого товара в обход списка: форма сбрасывает его, публиковать нечего.
    Livewire::test(CreateOffer::class)
        ->set('kind', 'item')
        ->set('product_id', $foreign->id)
        ->assertSet('product_id', null)
        ->set('original_price', '1000')
        ->set('price', '500')
        ->call('publish')
        ->assertHasErrors(['product_id']);

    expect(fn () => app(PublishOffer::class)->handle($this->partner, itemOfferData(), $foreign))
        ->toThrow(AuthorizationException::class);

    expect(Offer::count())->toBe(0);
});

test('сюрприз-бокс с товаром каталога не публикуется', function () {
    expectValidationError(fn () => app(PublishOffer::class)->handle($this->partner, [
        ...itemOfferData(),
        'kind' => OfferKind::SurpriseBox,
        'title' => 'Сюрприз-бокс',
        'description' => null,
    ], $this->product), 'product_id');
});

test('снимок: правка и архив товара не меняют опубликованный офер', function () {
    $offer = app(PublishOffer::class)->handle($this->partner, itemOfferData(), $this->product);
    $snapshot = $offer->only(['title', 'description', 'image_path', 'thumb_path']);

    app(SaveProduct::class)->handle($this->partner, [
        'name' => 'Торт «Наполеон»',
        'description' => 'Другой торт',
        'default_original_price' => 90000,
    ], $this->product);
    $this->product->forceFill(['image_path' => 'products/1/new.webp', 'thumb_path' => 'products/1/new-thumb.webp'])->save();
    app(ArchiveProduct::class)->handle($this->product);

    expect($offer->fresh()->only(['title', 'description', 'image_path', 'thumb_path']))->toBe($snapshot);
});

test('«Повторить вчерашний» переносит товар и берёт его текущие название и фото', function () {
    $yesterday = Offer::factory()->fromProduct($this->product)->create([
        'original_price' => 120000,
        'price' => 60000,
        'pickup_start' => CarbonImmutable::parse('2026-12-02 19:00'),
        'pickup_end' => CarbonImmutable::parse('2026-12-02 21:00'),
    ]);

    // После вчерашней публикации товар переименовали и сменили фото.
    $this->product->forceFill([
        'name' => 'Медовик (новый рецепт)',
        'image_path' => 'products/1/today.webp',
        'thumb_path' => 'products/1/today-thumb.webp',
    ])->save();

    Livewire::test(CreateOffer::class)
        ->call('repeat', $yesterday->id)
        ->assertSet('kind', 'item')
        ->assertSet('product_id', $this->product->id)
        ->assertSet('title', 'Медовик (новый рецепт)')
        ->assertSet('price', '600')
        ->set('best_before', today()->toDateString())
        ->call('publish')
        ->assertHasNoErrors();

    $offer = Offer::latest('id')->first();

    expect($offer->product_id)->toBe($this->product->id)
        ->and($offer->title)->toBe('Медовик (новый рецепт)')
        ->and($offer->image_path)->toBe('products/1/today.webp');
});

test('«Повторить вчерашний» берёт обычную цену из товара, а цену со скидкой — из вчерашнего офера', function () {
    $yesterday = Offer::factory()->fromProduct($this->product)->create([
        'original_price' => 120000,
        'price' => 60000,
        'pickup_start' => CarbonImmutable::parse('2026-12-02 19:00'),
        'pickup_end' => CarbonImmutable::parse('2026-12-02 21:00'),
    ]);
    // Со вчера обычная цена товара выросла: 1200 → 1500 сом.
    $this->product->forceFill(['default_original_price' => 150000])->save();

    Livewire::test(CreateOffer::class)
        ->call('repeat', $yesterday->id)
        ->assertSet('original_price', '1500')
        ->assertSet('price', '600');
});

test('«Повторить вчерашний» берёт обычную цену из вчерашнего офера, если в товаре её нет', function () {
    $yesterday = Offer::factory()->fromProduct($this->product)->create([
        'original_price' => 110000,
        'price' => 60000,
        'pickup_start' => CarbonImmutable::parse('2026-12-02 19:00'),
        'pickup_end' => CarbonImmutable::parse('2026-12-02 21:00'),
    ]);
    $this->product->forceFill(['default_original_price' => null])->save();

    Livewire::test(CreateOffer::class)
        ->call('repeat', $yesterday->id)
        ->assertSet('original_price', '1100')
        ->assertSet('price', '600');
});

test('«Повторить вчерашний»: если обычная цена товара упала и скидка стала меньше 20%, форма показывает ошибку', function () {
    $yesterday = Offer::factory()->fromProduct($this->product)->create([
        'original_price' => 120000,
        'price' => 60000,
        'pickup_start' => CarbonImmutable::parse('2026-12-02 19:00'),
        'pickup_end' => CarbonImmutable::parse('2026-12-02 21:00'),
    ]);
    // 700 сом обычная, 600 со скидкой: скидка ~14% < 20%.
    $this->product->forceFill(['default_original_price' => 70000])->save();

    Livewire::test(CreateOffer::class)
        ->call('repeat', $yesterday->id)
        ->assertSet('original_price', '700')
        ->set('best_before', today()->toDateString())
        ->call('publish')
        ->assertHasErrors(['price']);

    expect(Offer::count())->toBe(1);
});

test('выбор товара в форме: первая опция пустая, выбранный товар публикуется', function () {
    Livewire::test(CreateOffer::class)
        ->set('kind', 'item')
        ->assertSeeHtml('data-test="product-option-empty"')
        ->assertDontSeeHtml('class="placeholder"')
        ->set('product_id', $this->product->id)
        ->assertSet('title', 'Торт «Медовик»')
        ->set('price', '600')
        ->set('best_before', today()->toDateString())
        ->call('publish')
        ->assertHasNoErrors();

    expect(Offer::sole()->product_id)->toBe($this->product->id);
});

test('без выбранного товара — одна ошибка «Выберите товар из каталога.»', function () {
    $component = Livewire::test(CreateOffer::class)
        ->set('kind', 'item')
        ->set('product_id', '')
        ->set('original_price', '1200')
        ->set('price', '600')
        ->set('best_before', today()->toDateString())
        ->call('publish')
        ->assertHasErrors(['product_id']);

    expect($component->errors()->get('product_id'))->toBe(['Выберите товар из каталога.'])
        ->and($component->errors()->count())->toBe(1)
        ->and(Offer::count())->toBe(0);
});

test('«Повторить вчерашний» недоступен, если товар в архиве или офер без каталога', function () {
    $fromArchived = Offer::factory()->fromProduct($this->product)->create([
        'pickup_start' => CarbonImmutable::parse('2026-12-02 19:00'),
        'pickup_end' => CarbonImmutable::parse('2026-12-02 21:00'),
    ]);
    $legacy = Offer::factory()->item()->for($this->partner)->create([
        'pickup_start' => CarbonImmutable::parse('2026-12-02 18:00'),
        'pickup_end' => CarbonImmutable::parse('2026-12-02 20:00'),
    ]);
    app(ArchiveProduct::class)->handle($this->product);

    Livewire::test(CreateOffer::class)
        ->assertSeeHtml('data-test="repeat-blocked-'.$fromArchived->id.'"')
        ->assertSeeHtml('data-test="repeat-blocked-'.$legacy->id.'"')
        ->call('repeat', $fromArchived->id)
        ->assertHasErrors(['product_id'])
        ->assertSet('kind', 'surprise_box');
});

test('при переключении на сюрприз-бокс товар сбрасывается', function () {
    Livewire::test(CreateOffer::class)
        ->set('kind', 'item')
        ->set('product_id', $this->product->id)
        ->set('kind', 'surprise_box')
        ->assertSet('product_id', null)
        ->assertSet('title', 'Сюрприз-бокс');
});
