<?php

namespace App\Actions\Demo;

use App\Actions\Offers\PublishOffer;
use App\Actions\Reservations\MarkNoShows;
use App\Enums\OfferKind;
use App\Enums\OfferStatus;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Product;
use App\Models\Reservation;
use Carbon\CarbonImmutable;
use Illuminate\Support\Facades\DB;

/**
 * Демо-предложения для показа: видны в ленте круглосуточно.
 *
 * Демо-предложение узнаём по шаблону из TEMPLATES: заведение (по имени) + название
 * бокса или товар каталога. Колонки-признака в offers нет, а миграций для демо
 * не делаем. Обновляется только самый свежий офер шаблона; прошлые остаются историей.
 *
 * Окно: начало — 30 минут назад (но не раньше начала дня), конец — 23:59 текущего дня.
 * Через полночь не переходит: ночью планировщик (раз в час) открывает окно нового дня.
 * Обновление считается повторной публикацией в начале окна (created_at = pickup_start),
 * поэтому правило 2 «окно заканчивается не позже 24 ч после публикации» выполняется.
 *
 * Вызывается из команды demo:refresh (только local/testing или DEMO_MODE) и из DemoOffersSeeder.
 */
class RefreshDemoOffers
{
    /**
     * slug => шаблон. kind=item берёт название, описание и обычную цену из товара каталога.
     */
    public const TEMPLATES = [
        'tandyr-box' => ['partner' => 'Тёплый тандыр', 'kind' => 'surprise_box', 'title' => 'Сюрприз-бокс с выпечкой', 'description' => 'Примерно: 2 самсы, лепёшка, 3 булочки.', 'original_price' => 60000, 'price' => 30000, 'quantity' => 6],
        'tandyr-samsa' => ['partner' => 'Тёплый тандыр', 'kind' => 'item', 'title' => 'Самса с говядиной', 'description' => null, 'original_price' => null, 'price' => 8000, 'quantity' => 6],
        'coffee-box' => ['partner' => 'Зерно и пар', 'kind' => 'surprise_box', 'title' => 'Кофейный сюрприз-бокс', 'description' => 'Печенье, маффин и круассан.', 'original_price' => 40000, 'price' => 20000, 'quantity' => 4],
        'honey-box' => ['partner' => 'Медовый слой', 'kind' => 'surprise_box', 'title' => 'Пирожные к чаю', 'description' => 'Ассорти из 4 пирожных.', 'original_price' => 48000, 'price' => 28000, 'quantity' => 3],
        'kazan-box' => ['partner' => 'Казан у арыка', 'kind' => 'surprise_box', 'title' => 'Плов на вынос', 'description' => 'Порция плова и салат — что осталось к вечеру.', 'original_price' => 50000, 'price' => 30000, 'quantity' => 5],
    ];

    public function __construct(
        private PublishOffer $publishOffer,
        private MarkNoShows $markNoShows,
    ) {}

    /**
     * @return array<string, string> slug => что сделано: created | refreshed | skipped: причина
     */
    public function handle(): array
    {
        // Сначала — тот же шаг, что планировщик делает каждые 5 минут. Иначе бронь reserved,
        // срок которой уже прошёл (а планировщик её ещё не отметил), после переноса окна
        // снова стала бы активной. Активные брони этот шаг не трогает.
        $this->markNoShows->handle();

        // Окно не переходит через полночь: с 30 минут назад (но не раньше начала дня)
        // до конца текущего дня. Окно короче 24 ч — правило 2 выполняется с запасом.
        $now = CarbonImmutable::now();
        $start = $now->subMinutes(30)->startOfMinute()->max($now->startOfDay());
        $end = $now->endOfDay();

        $result = [];
        foreach (self::TEMPLATES as $slug => $template) {
            $result[$slug] = $this->refreshOne($template, $start, $end);
        }

        return $result;
    }

    /**
     * @param  array{partner: string, kind: string, title: string, description: ?string, original_price: ?int, price: int, quantity: int}  $template
     */
    private function refreshOne(array $template, CarbonImmutable $start, CarbonImmutable $end): string
    {
        $partner = Partner::where('name', $template['partner'])->first();
        if ($partner === null || ! $partner->isActive()) {
            return 'skipped: нет одобренного заведения';
        }

        $product = null;
        if ($template['kind'] === OfferKind::Item->value) {
            // Товар создаёт сид каталога (или DemoOffersSeeder); команда его не заводит.
            $product = Product::where('partner_id', $partner->id)->where('name', $template['title'])->first();
            if ($product === null || $product->isArchived()) {
                return 'skipped: нет товара в каталоге или он в архиве';
            }
        }

        $latest = $partner->offers()
            ->when($product, fn ($q) => $q->where('product_id', $product?->id), fn ($q) => $q->where('kind', OfferKind::SurpriseBox)->where('title', $template['title']))
            ->latest('id')
            ->first();

        // Остановленную заведением продажу не возобновляем: это его решение.
        // Вместо неё публикуем новое предложение по тому же шаблону.
        if ($latest === null || $latest->status === OfferStatus::Cancelled) {
            if ($product !== null && $product->default_original_price === null) {
                return 'skipped: у товара не задана обычная цена';
            }

            $this->publish($partner, $template, $product, $start, $end);

            return 'created';
        }

        $this->extend($latest, $start, $end);

        return 'refreshed';
    }

    /**
     * @param  array{partner: string, kind: string, title: string, description: ?string, original_price: ?int, price: int, quantity: int}  $template
     */
    private function publish(Partner $partner, array $template, ?Product $product, CarbonImmutable $start, CarbonImmutable $end): void
    {
        $this->publishOffer->handle($partner, [
            'kind' => $product ? OfferKind::Item : OfferKind::SurpriseBox,
            'title' => $template['title'],
            'description' => $template['description'],
            // Обычная цена офера-товара — из товара, как в форме заведения.
            'original_price' => (int) ($product === null ? $template['original_price'] : $product->default_original_price),
            'price' => $template['price'],
            'quantity_total' => $template['quantity'],
            'pickup_start' => $start,
            'pickup_end' => $end,
            'best_before' => $product ? $end->startOfDay() : null,
        ], $product);
    }

    /**
     * Переносит окно существующего офера. Брони не меняем: остаток = всего − штуки
     * в активных бронях, поэтому они остаются в силе и место за ними сохраняется.
     */
    private function extend(Offer $offer, CarbonImmutable $start, CarbonImmutable $end): void
    {
        DB::transaction(function () use ($offer, $start, $end) {
            $offer = Offer::lockForUpdate()->findOrFail($offer->id);

            $held = (int) Reservation::where('offer_id', $offer->id)->active()->sum('quantity');
            $available = max(0, $offer->quantity_total - $held);

            $offer->forceFill([
                'pickup_start' => $start,
                'pickup_end' => $end,
                // Срок годности — сегодня: pickup_end (23:59) не позже конца дня best_before (правило 3).
                'best_before' => $offer->kind === OfferKind::Item ? $end->startOfDay() : null,
                'quantity_available' => $available,
                'status' => $available > 0 ? OfferStatus::Active : OfferStatus::SoldOut,
                'created_at' => $start,
            ])->save();
        }, attempts: 3);
    }
}
