<?php

namespace App\Actions\Offers;

use App\Enums\OfferKind;
use App\Enums\OfferStatus;
use App\Models\Offer;
use App\Models\Partner;
use App\Models\Product;
use Carbon\CarbonImmutable;
use Illuminate\Auth\Access\AuthorizationException;
use Illuminate\Validation\ValidationException;

/**
 * Публикация офера. Здесь проверяются бизнес-правила 1–3 из CLAUDE.md:
 * скидка, окно выдачи и срок годности. Формат полей (обязательность,
 * числа) проверяет форма, а эти правила — здесь, чтобы их нельзя было
 * обойти, откуда бы ни пришёл вызов.
 *
 * Офер-товар создаётся только из товара каталога и хранит снимок товара:
 * название, описание и фото копируются в офер. Правка или архив товара
 * потом не меняют то, что покупатель уже видел и забронировал.
 */
class PublishOffer
{
    /**
     * У офера-товара title и description берутся из $product, а не из $data.
     *
     * @param  array{kind: OfferKind, title?: string, description?: ?string, original_price: int, price: int, quantity_total: int, pickup_start: CarbonImmutable, pickup_end: CarbonImmutable, best_before: ?CarbonImmutable}  $data
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    public function handle(Partner $partner, array $data, ?Product $product = null): Offer
    {
        // Policy уже проверила это в форме, но Action не должен полагаться на вызывающего.
        if (! $partner->isActive()) {
            throw new AuthorizationException(__('Заведение ещё не одобрено или приостановлено.'));
        }

        $this->ensureDiscount($data['original_price'], $data['price']);
        $this->ensurePickupWindow($data['pickup_start'], $data['pickup_end']);

        if ($data['kind'] === OfferKind::Item) {
            $product = $this->ensureProductUsable($partner, $product);
            $this->ensureBestBefore($data['best_before'], $data['pickup_end']);

            // Снимок товара на момент публикации.
            $data['title'] = $product->name;
            $data['description'] = $product->description;
        } else {
            if ($product !== null) {
                throw ValidationException::withMessages([
                    'product_id' => __('Сюрприз-бокс публикуется без товара каталога.'),
                ]);
            }

            // У сюрприз-бокса состав заранее неизвестен, срока годности нет.
            $data['best_before'] = null;
        }

        $offer = new Offer($data);
        $offer->partner_id = $partner->id;
        $offer->product_id = $product?->id;
        $offer->image_path = $product?->image_path;
        $offer->thumb_path = $product?->thumb_path;
        $offer->quantity_available = $data['quantity_total'];
        $offer->status = OfferStatus::Active;
        $offer->save();

        return $offer;
    }

    /**
     * Офер-товар — только из неархивного товара своего заведения.
     * Чужой товар — это вопрос доступа (403), а не ошибка ввода.
     *
     * @throws ValidationException
     * @throws AuthorizationException
     */
    private function ensureProductUsable(Partner $partner, ?Product $product): Product
    {
        if ($product === null) {
            throw ValidationException::withMessages([
                'product_id' => __('Выберите товар из каталога.'),
            ]);
        }

        if ($product->partner_id !== $partner->id) {
            throw new AuthorizationException(__('Это товар другого заведения.'));
        }

        if ($product->isArchived()) {
            throw ValidationException::withMessages([
                'product_id' => __('Товар в архиве. Верните его из архива в «Мои товары».'),
            ]);
        }

        return $product;
    }

    /**
     * price <= original_price * 0.8. Сравниваем в целых числах:
     * price * 100 <= original_price * (100 - 20).
     */
    private function ensureDiscount(int $originalPrice, int $price): void
    {
        $minPercent = config('foodrescue.offer.min_discount_percent');

        if ($price * 100 > $originalPrice * (100 - $minPercent)) {
            throw ValidationException::withMessages([
                'price' => __('Скидка должна быть не меньше :percent%.', ['percent' => $minPercent]),
            ]);
        }
    }

    private function ensurePickupWindow(CarbonImmutable $start, CarbonImmutable $end): void
    {
        $maxHours = config('foodrescue.offer.max_pickup_window_hours');

        if ($end->lessThanOrEqualTo($start)) {
            throw ValidationException::withMessages([
                'pickup_end' => __('Конец окна выдачи должен быть позже начала.'),
            ]);
        }

        if (! $end->isFuture()) {
            throw ValidationException::withMessages([
                'pickup_end' => __('Окно выдачи уже закончилось.'),
            ]);
        }

        if ($end->greaterThan(now()->addHours($maxHours))) {
            throw ValidationException::withMessages([
                'pickup_end' => __('Окно выдачи должно закончиться не позже чем через :hours ч.', ['hours' => $maxHours]),
            ]);
        }
    }

    /**
     * Товар с истёкшим сроком продавать нельзя ни при каких условиях,
     * поэтому и забрать его можно только до конца дня best_before.
     */
    private function ensureBestBefore(?CarbonImmutable $bestBefore, CarbonImmutable $end): void
    {
        if ($bestBefore === null) {
            throw ValidationException::withMessages([
                'best_before' => __('Укажите, до какого числа годен товар.'),
            ]);
        }

        if ($bestBefore->startOfDay()->lessThan(today())) {
            throw ValidationException::withMessages([
                'best_before' => __('Срок годности уже истёк.'),
            ]);
        }

        if ($end->greaterThan($bestBefore->endOfDay())) {
            throw ValidationException::withMessages([
                'pickup_end' => __('Окно выдачи должно закончиться до конца дня, когда истекает срок годности.'),
            ]);
        }
    }
}
