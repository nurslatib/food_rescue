<?php

namespace App\Actions\Products;

use App\Models\Partner;
use App\Models\Product;
use Illuminate\Http\UploadedFile;
use Illuminate\Validation\ValidationException;

/**
 * Создание или правка товара каталога. Опубликованные оферы правка не меняет:
 * они хранят свой снимок названия, описания и фото (см. PublishOffer).
 */
class SaveProduct
{
    public function __construct(private ProcessProductPhoto $processPhoto) {}

    /**
     * Старый файл фото при замене не удаляем: на него ссылаются оферы,
     * опубликованные раньше, и их карточки должны остаться с картинкой.
     *
     * @param  array{name: string, description: ?string, default_original_price: ?int}  $data
     *
     * @throws ValidationException
     */
    public function handle(Partner $partner, array $data, ?Product $product = null, ?UploadedFile $photo = null): Product
    {
        $product ??= new Product;
        $product->fill($data);
        $product->partner_id = $partner->id;

        if ($photo !== null) {
            $paths = $this->processPhoto->handle($partner->id, $photo);
            $product->image_path = $paths['image_path'];
            $product->thumb_path = $paths['thumb_path'];
        }

        $product->save();

        return $product;
    }
}
