<?php

namespace App\Actions\Products;

use App\Models\Partner;
use App\Models\Product;

/**
 * Создание или правка товара каталога. Опубликованные оферы правка не меняет:
 * они хранят свой снимок названия, описания и фото (см. PublishOffer).
 */
class SaveProduct
{
    /**
     * @param  array{name: string, description: ?string, default_original_price: ?int}  $data
     */
    public function handle(Partner $partner, array $data, ?Product $product = null): Product
    {
        $product ??= new Product;
        $product->fill($data);
        $product->partner_id = $partner->id;
        $product->save();

        return $product;
    }
}
