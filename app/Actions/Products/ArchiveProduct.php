<?php

namespace App\Actions\Products;

use App\Models\Product;

/**
 * Архив вместо удаления: на товар ссылаются опубликованные оферы, а вернуть его
 * в продажу можно одной кнопкой. Из архивного товара новый офер не опубликовать.
 */
class ArchiveProduct
{
    public function handle(Product $product): Product
    {
        // Повторное нажатие не сдвигает время архивации.
        $product->archived_at ??= now();
        $product->save();

        return $product;
    }
}
