<?php

namespace App\Actions\Products;

use App\Models\Product;

class RestoreProduct
{
    public function handle(Product $product): Product
    {
        $product->archived_at = null;
        $product->save();

        return $product;
    }
}
