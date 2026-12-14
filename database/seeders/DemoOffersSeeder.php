<?php

namespace Database\Seeders;

use App\Actions\Demo\RefreshDemoOffers;
use App\Enums\OfferKind;
use App\Models\Partner;
use App\Models\Product;
use Illuminate\Database\Seeder;

/**
 * Предложения для ленты: 5 штук, разные типы заведений, 4 сюрприз-бокса и 1 товар
 * из каталога. Окно — от 30 минут назад до 23:59 сегодня, как у команды demo:refresh:
 * после migrate:fresh --seed лента сразу полная на сутки вперёд.
 *
 * Запускается и отдельно: sail artisan db:seed --class=DemoOffersSeeder
 * - Остальные данные не трогает: создаёт оферы (и товар каталога, если его нет).
 * - Без дублей: у каждого шаблона обновляется самый свежий офер, новый создаётся,
 *   только если его нет или продажу остановили. Шаблоны — RefreshDemoOffers::TEMPLATES.
 * - Новые оферы публикуются через PublishOffer: те же правила, что в приложении.
 */
class DemoOffersSeeder extends Seeder
{
    public function run(): void
    {
        $this->ensureCatalogProducts();

        foreach (app(RefreshDemoOffers::class)->handle() as $slug => $outcome) {
            $this->command?->info("{$slug}: {$outcome}");
        }
    }

    /**
     * Товар каталога для офера-товара: если сид запущен на базе без каталога — создаём.
     */
    private function ensureCatalogProducts(): void
    {
        foreach (RefreshDemoOffers::TEMPLATES as $template) {
            $partner = Partner::where('name', $template['partner'])->first();
            if ($template['kind'] !== OfferKind::Item->value || $partner === null) {
                continue;
            }

            [$description, $originalPrice] = CatalogSeeder::TANDYR_PRODUCTS[$template['title']];
            $product = Product::firstOrNew(['partner_id' => $partner->id, 'name' => $template['title']]);
            if (! $product->exists) {
                $product->partner_id = $partner->id;
                $product->fill(['description' => $description, 'default_original_price' => $originalPrice])->save();
            }
        }
    }
}
