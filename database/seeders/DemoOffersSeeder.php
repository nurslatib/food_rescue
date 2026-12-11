<?php

namespace Database\Seeders;

use App\Actions\Offers\PublishOffer;
use App\Enums\OfferKind;
use App\Enums\OfferStatus;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Database\Eloquent\Builder;
use Illuminate\Database\Eloquent\Relations\HasMany;
use Illuminate\Database\Seeder;

/**
 * Предложения для ленты «на сегодня» с окнами выдачи от текущего времени:
 * 5 штук, разные типы заведений, 4 сюрприз-бокса и 1 товар из каталога.
 *
 * Запускается и отдельно, перед показом: sail artisan db:seed --class=DemoOffersSeeder
 * - Остальные данные не трогает: только создаёт оферы (и товар каталога, если его нет).
 * - Без дублей: если у заведения уже есть такое предложение с незакончившимся окном,
 *   оно остаётся как есть (вместе с бронями). Новое создаётся, только когда окно
 *   прошлого закончилось — тогда старое в ленте уже не видно.
 * - Публикует через PublishOffer: те же правила скидки, окна и срока годности,
 *   что и в приложении.
 */
class DemoOffersSeeder extends Seeder
{
    public function run(): void
    {
        $now = now();

        $this->box('Тёплый тандыр', 'Сюрприз-бокс с выпечкой', 'Примерно: 2 самсы, лепёшка, 3 булочки.', 60000, 30000, 6,
            // Окно уже идёт — фильтр «можно забрать сейчас».
            $now->subMinutes(30), $now->addHours(2));

        $this->catalogItem('Тёплый тандыр', 'Самса с говядиной', 8000, 6,
            // Годен сегодня: окно обрезано концом дня, если сид запустили поздно.
            $now, min($now->addHours(3), $now->endOfDay()));

        $this->box('Зерно и пар', 'Кофейный сюрприз-бокс', 'Печенье, маффин и круассан.', 40000, 20000, 4,
            $now->addMinutes(30), $now->addHours(3));

        $this->box('Медовый слой', 'Пирожные к чаю', 'Ассорти из 4 пирожных.', 48000, 28000, 3,
            $now->addHour(), $now->addHours(3));

        $this->box('Казан у арыка', 'Плов на вынос', 'Порция плова и салат — что осталось к вечеру.', 50000, 30000, 5,
            $now->addHour(), $now->addHours(4));
    }

    private function box(string $partnerName, string $title, string $description, int $originalPrice, int $price, int $quantity, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $partner = $this->partner($partnerName);

        if ($partner === null || $this->stillListed($partner->offers()->where('title', $title))) {
            return;
        }

        app(PublishOffer::class)->handle($partner, [
            'kind' => OfferKind::SurpriseBox,
            'title' => $title,
            'description' => $description,
            'original_price' => $originalPrice,
            'price' => $price,
            'quantity_total' => $quantity,
            'pickup_start' => $start,
            'pickup_end' => $end,
            'best_before' => null,
        ]);

        $this->command?->info("Создано: {$partnerName} — {$title}");
    }

    private function catalogItem(string $partnerName, string $productName, int $price, int $quantity, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $partner = $this->partner($partnerName);

        if ($partner === null) {
            return;
        }

        // Товар каталога: берём существующий, а если сид запущен на базе без каталога — создаём.
        [$description, $originalPrice] = CatalogSeeder::TANDYR_PRODUCTS[$productName];
        $product = Product::firstOrNew(['partner_id' => $partner->id, 'name' => $productName]);
        if (! $product->exists) {
            $product->partner_id = $partner->id;
            $product->fill(['description' => $description, 'default_original_price' => $originalPrice])->save();
        }

        if ($product->isArchived() || $this->stillListed($partner->offers()->where('product_id', $product->id))) {
            return;
        }

        app(PublishOffer::class)->handle($partner, [
            'kind' => OfferKind::Item,
            'original_price' => $product->default_original_price ?? $originalPrice,
            'price' => $price,
            'quantity_total' => $quantity,
            'pickup_start' => $start,
            'pickup_end' => $end,
            'best_before' => $start->startOfDay(),
        ], $product);

        $this->command?->info("Создано: {$partnerName} — {$productName} (товар из каталога)");
    }

    /**
     * Такое предложение уже есть в продаже (или распродано), и его окно не закончилось.
     *
     * @param  Builder<Offer>|HasMany<Offer, Partner>  $query
     */
    private function stillListed($query): bool
    {
        return $query->whereIn('status', [OfferStatus::Active, OfferStatus::SoldOut])
            ->where('pickup_end', '>', now())
            ->exists();
    }

    /**
     * Одобренное заведение по имени. Если его нет (база без сидов) или оно
     * приостановлено — предложение пропускаем, а не падаем.
     */
    private function partner(string $name): ?Partner
    {
        $partner = Partner::where('name', $name)->first();

        if ($partner === null || ! $partner->isActive()) {
            $this->command?->warn("Пропущено: нет одобренного заведения «{$name}».");

            return null;
        }

        return $partner;
    }
}
