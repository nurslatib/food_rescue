<?php

namespace Database\Seeders;

use App\Models\Partner;
use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Каталог «Тёплого тандыра»: товары без фото — в ленте у них картинка по типу
 * заведения. Повторный запуск не создаёт дублей (ищем по названию).
 */
class CatalogSeeder extends Seeder
{
    /**
     * Название => [описание, обычная цена в тыйынах].
     *
     * @var array<string, array{string, int}>
     */
    public const TANDYR_PRODUCTS = [
        'Самса с говядиной' => ['Слоёная, из тандыра, 1 шт.', 12000],
        'Лепёшка тандырная' => ['Круглая, с кунжутом.', 4000],
        'Самса с тыквой' => ['Постная, 1 шт.', 9000],
        'Боорсоки, 500 г' => ['Пакет свежих боорсоков.', 15000],
    ];

    public function run(): void
    {
        $tandyr = Partner::where('name', 'Тёплый тандыр')->first();

        if ($tandyr === null) {
            $this->command?->warn('Нет заведения «Тёплый тандыр» — каталог не создан.');

            return;
        }

        foreach (self::TANDYR_PRODUCTS as $name => [$description, $price]) {
            $product = Product::firstOrNew(['partner_id' => $tandyr->id, 'name' => $name]);
            $product->partner_id = $tandyr->id;
            $product->fill(['description' => $description, 'default_original_price' => $price]);
            $product->save();
        }
    }
}
