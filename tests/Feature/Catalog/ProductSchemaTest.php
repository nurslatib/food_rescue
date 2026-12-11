<?php

use App\Enums\OfferKind;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Product;
use Illuminate\Database\QueryException;

test('у сюрприз-бокса не может быть товара каталога', function () {
    $product = Product::factory()->create();

    expect(fn () => Offer::factory()->for($product->partner)->create(['product_id' => $product->id]))
        ->toThrow(QueryException::class, 'offers_surprise_box_without_product_check');
});

test('офер-товар из каталога сохраняется со ссылкой на товар и снимком', function () {
    $product = Product::factory()->withPhoto()->create();
    $offer = Offer::factory()->fromProduct($product)->create();

    expect($offer->kind)->toBe(OfferKind::Item)
        ->and($offer->product->is($product))->toBeTrue()
        ->and($offer->title)->toBe($product->name)
        ->and($offer->thumb_path)->toBe($product->thumb_path)
        ->and($product->offers()->count())->toBe(1);
});

test('старый офер-товар без товара каталога допустим', function () {
    expect(Offer::factory()->item()->create()->product_id)->toBeNull();
});

// Ошибка CHECK обрывает транзакцию теста, поэтому одна проверка — один тест.
test('у товара фото и миниатюра бывают только парой', function () {
    expect(fn () => Product::factory()->create(['image_path' => 'products/1/a.webp']))
        ->toThrow(QueryException::class, 'products_image_pair_check');
});

test('у офера фото и миниатюра бывают только парой', function () {
    expect(fn () => Offer::factory()->item()->create(['thumb_path' => 'products/1/a.webp']))
        ->toThrow(QueryException::class, 'offers_image_pair_check');
});

test('обычная цена товара, если указана, больше нуля', function () {
    expect(fn () => Product::factory()->create(['default_original_price' => 0]))
        ->toThrow(QueryException::class, 'products_default_original_price_check');
});

test('обычную цену товара можно не указывать', function () {
    expect(Product::factory()->create(['default_original_price' => null])->default_original_price)->toBeNull();
});

test('товар, на который ссылается офер, удалить нельзя', function () {
    $product = Product::factory()->create();
    Offer::factory()->fromProduct($product)->create();

    expect(fn () => $product->delete())->toThrow(QueryException::class);
});

test('скоуп notArchived оставляет только товары не в архиве', function () {
    $partner = Partner::factory()->create();
    $active = Product::factory()->for($partner)->create();
    Product::factory()->for($partner)->archived()->create();

    expect($partner->products()->notArchived()->pluck('id')->all())->toBe([$active->id]);
});
