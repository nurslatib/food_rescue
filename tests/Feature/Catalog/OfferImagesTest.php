<?php

use App\Enums\PartnerType;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Product;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->bakery = Partner::factory()->create(['type' => PartnerType::Bakery]);
});

test('для каждого типа заведения есть цвета и SVG-картинка по умолчанию', function (PartnerType $type) {
    $svg = file_get_contents(public_path("images/defaults/{$type->value}.svg"));
    $colors = $type->defaultImageColors();

    expect($colors['bg'])->toMatch('/^#[0-9A-F]{6}$/')
        ->and($colors['fg'])->toMatch('/^#[0-9A-F]{6}$/')
        ->and($svg)->toStartWith('<svg')
        // Линии иконки — того же цвета, что в enum; фона в файле нет (его задаёт блок).
        ->and($svg)->toContain('stroke="'.$colors['fg'].'"')
        ->and($svg)->not->toContain('<rect')
        ->and($type->defaultImageUrl())->toEndWith("/images/defaults/{$type->value}.svg");
})->with(PartnerType::cases());

test('у сюрприз-бокса — фото пакета по типу заведения', function () {
    $offer = Offer::factory()->for($this->bakery)->create(['title' => 'Бокс у дома']);

    expect($offer->thumbUrl())->toBe(PartnerType::Bakery->defaultImageUrl())
        ->and($offer->imageUrl())->toBe(PartnerType::Bakery->defaultImageUrl())
        // Иконка декоративная: тип заведения и так написан рядом текстом.
        ->and($offer->imageAlt())->toBe('');

    $this->get(route('home'))->assertOk()
        ->assertSee('src="'.PartnerType::Bakery->boxImageUrl().'"', escape: false)
        ->assertSee('alt=""', escape: false)
        ->assertSee('object-cover', escape: false)
        ->assertSee('loading="lazy"', escape: false);
    $this->get(route('offers.show', $offer))->assertOk()
        ->assertSee('src="'.PartnerType::Bakery->boxImageUrl().'"', escape: false);
});

test('у товара с фото — srcset в ленте и полное фото в карточке', function () {
    $product = Product::factory()->for($this->bakery)->withPhoto()->create(['name' => 'Торт «Медовик»']);
    $offer = Offer::factory()->fromProduct($product)->create();
    $disk = Storage::disk('public');

    // В ленте браузер сам выберет файл по ширине карточки: миниатюра 400w или полное 1200w.
    $this->get(route('home'))->assertOk()
        ->assertSee('src="'.$disk->url($product->thumb_path).'"', escape: false)
        ->assertSee('srcset="'.$disk->url($product->thumb_path).' 400w, '.$disk->url($product->image_path).' 1200w"', escape: false)
        ->assertSee('sizes="(min-width: 1024px) 384px, (min-width: 768px) 50vw, 100vw"', escape: false)
        ->assertSee('width="400"', escape: false)
        ->assertSee('alt="Торт «Медовик»"', escape: false);

    $this->get(route('offers.show', $offer))->assertOk()
        ->assertSee('src="'.$disk->url($product->image_path).'"', escape: false)
        ->assertSee('alt="Торт «Медовик»"', escape: false);
});

test('у товара без фото — картинка по типу заведения', function () {
    $offer = Offer::factory()->fromProduct(Product::factory()->for($this->bakery)->create())->create();

    expect($offer->hasPhoto())->toBeFalse()
        ->and($offer->thumbUrl())->toBe(PartnerType::Bakery->defaultImageUrl());

    $this->get(route('offers.show', $offer))->assertOk()
        ->assertSee('src="'.PartnerType::Bakery->defaultImageUrl().'"', escape: false);
});

test('старый офер-товар без каталога — картинка по типу заведения', function () {
    $offer = Offer::factory()->item()->for($this->bakery)->create();

    expect($offer->imageUrl())->toBe(PartnerType::Bakery->defaultImageUrl());
});

test('у бокса картинка по типу, даже если пути к фото как-то оказались в базе', function () {
    $offer = Offer::factory()->for($this->bakery)->create([
        'image_path' => 'products/1/x.webp',
        'thumb_path' => 'products/1/y.webp',
    ]);

    expect($offer->hasPhoto())->toBeFalse()
        ->and($offer->thumbUrl())->toBe(PartnerType::Bakery->defaultImageUrl());
});

it('для каждого типа заведения есть фото сюрприз-бокса', function (PartnerType $type) {
    expect(file_exists(public_path("images/boxes/{$type->value}.webp")))->toBeTrue();
})->with(PartnerType::cases());
