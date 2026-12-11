<?php

use App\Enums\PartnerType;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Product;
use Illuminate\Support\Facades\Storage;

beforeEach(function () {
    $this->bakery = Partner::factory()->create(['type' => PartnerType::Bakery]);
});

test('для каждого типа заведения есть цвет и SVG-картинка по умолчанию', function (PartnerType $type) {
    expect($type->color())->not->toBeEmpty()
        ->and(public_path("images/defaults/{$type->value}.svg"))->toBeFile()
        ->and(file_get_contents(public_path("images/defaults/{$type->value}.svg")))->toStartWith('<svg')
        ->and($type->defaultImageUrl())->toEndWith("/images/defaults/{$type->value}.svg");
})->with(PartnerType::cases());

test('у сюрприз-бокса — картинка по типу заведения', function () {
    $offer = Offer::factory()->for($this->bakery)->create(['title' => 'Бокс у дома']);

    expect($offer->thumbUrl())->toBe(PartnerType::Bakery->defaultImageUrl())
        ->and($offer->imageUrl())->toBe(PartnerType::Bakery->defaultImageUrl())
        ->and($offer->imageAlt())->toBe('Пекарня');

    $this->get(route('home'))->assertOk()
        ->assertSee('src="'.PartnerType::Bakery->defaultImageUrl().'"', escape: false)
        ->assertSee('alt="Пекарня"', escape: false)
        ->assertSee('loading="lazy"', escape: false);
    $this->get(route('offers.show', $offer))->assertOk()
        ->assertSee('src="'.PartnerType::Bakery->defaultImageUrl().'"', escape: false);
});

test('у товара с фото — его миниатюра в ленте и полное фото в карточке', function () {
    $product = Product::factory()->for($this->bakery)->withPhoto()->create(['name' => 'Торт «Медовик»']);
    $offer = Offer::factory()->fromProduct($product)->create();
    $disk = Storage::disk('public');

    $this->get(route('home'))->assertOk()
        ->assertSee('src="'.$disk->url($product->thumb_path).'"', escape: false)
        ->assertSee('alt="Торт «Медовик»"', escape: false)
        ->assertDontSee($disk->url($product->image_path));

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
